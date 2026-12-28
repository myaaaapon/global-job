<?php

namespace App\Infrastructure\Services;

use App\Domain\Services\JobBoardClientInterface;
use App\Domain\Services\JobBoardUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Greenhouse と Lever の公開ジョブボード API のクライアント
 *
 * 応答は他人が書いたデータのため、大きさ、型、長さを確かめてから返す。
 * 個人情報を保存しないように、決めた項目だけを残し、本文の連絡先を伏せる。
 * 例外のメッセージはログに残るため、応答の内容は含めない。
 */
class JobBoardClient implements JobBoardClientInterface
{
    private const USER_AGENT = 'global-job/1.0';

    private const TIMEOUT_SECONDS = 30;

    /**
     * 前のリクエストが終わってから次を送るまでの間隔。api.lever.co の robots.txt の Crawl-delay が 1 秒のため、下回らない。
     */
    private const INTERVAL_SECONDS = 1.0;

    /**
     * 再試行の回数の上限。待ち時間は 2、4、8 秒と倍にする。
     */
    private const MAX_RETRIES = 3;

    private const FIRST_BACKOFF_SECONDS = 2.0;

    /**
     * 残す項目。採用企業が自由に定義する metadata などは、担当者名が入り得るため含めない。
     */
    private const KEPT_KEYS = [
        'greenhouse' => [
            'id', 'title', 'absolute_url', 'content', 'location', 'departments', 'offices', 'company_name',
            'language', 'updated_at', 'first_published', 'application_deadline',
        ],
        'lever' => [
            'id', 'text', 'hostedUrl', 'applyUrl', 'createdAt', 'categories', 'country', 'workplaceType',
            'salaryRange', 'salaryDescription', 'salaryDescriptionPlain', 'description', 'descriptionPlain',
            'descriptionBody', 'descriptionBodyPlain', 'opening', 'openingPlain', 'lists', 'additional', 'additionalPlain',
        ],
    ];

    /**
     * メールアドレス、tel: のリンク、+ で始まる国際形式の電話番号。
     * 画像のファイル名の @2x は対象にしない。
     * 長い文字列で計算が膨らまないように、メールアドレスは語の途中から調べ直さない。
     */
    private const CONTACT_PATTERNS = [
        '/(?<![A-Za-z0-9._%+-])[A-Za-z0-9._%+-]++@(?!\dx\.)[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}/',
        '/(?<=tel:)[+0-9().\x20-]+/i',
        '/(?<![A-Za-z0-9])\+\d{1,3}(?:[\x20().-]{0,2}\d){7,12}(?!\d)/',
    ];

    private const REDACTED = '[削除]';

    /**
     * 展開した後の応答の上限。全件を1回で返す API のため、本文を含む大きな一覧が収まる大きさにする。
     */
    private const MAX_RESPONSE_BYTES = 10 * 1024 * 1024;

    private const CHUNK_BYTES = 8192;

    private const MAX_JSON_DEPTH = 64;

    /**
     * MySQL の text 型のカラムに入るバイト数
     */
    private const MAX_TEXT_BYTES = 65535;

    /**
     * string 型のカラムに入る文字数
     */
    private const MAX_URL_LENGTH = 255;

    /**
     * ホスト名の解釈が HTTP クライアントと食い違わないように、認証情報、ポート、エスケープを含まない形に限る。
     */
    private const ENDPOINT_PATTERN = '#\Ahttps://([a-z0-9.-]+)/[A-Za-z0-9._~/-]*(\?[A-Za-z0-9._~=&-]*)?\z#';

    /**
     * @var callable 秒数を受け取って待つ
     */
    private $sleep;

    /**
     * @var float|null 前のリクエストが終わった時刻
     */
    private $lastRequestEndedAt;

    /**
     * @param callable|null $sleep 秒数を受け取って待つ処理。テストで実際に待たないために差し替える
     */
    public function __construct($sleep = null)
    {
        $this->sleep = $sleep ?? function (float $seconds) {
            usleep((int) ($seconds * 1000000));
        };
    }

    /**
     * @param string $type 取得元の種別
     * @param string $endpoint 取得元の URL
     * @return array<int, array{external_id: string, url: string, content: string, raw_payload: string}|null>
     *     保存できる形でない求人は null
     * @throws JobBoardUnavailableException 許可していない URL の場合と、取得できない場合
     */
    public function fetch(string $type, string $endpoint): array
    {
        $this->assertAllowed($type, $endpoint);

        $decoded = json_decode($this->download($endpoint), true, self::MAX_JSON_DEPTH);
        $postings = $type === 'greenhouse' && is_array($decoded) ? ($decoded['jobs'] ?? null) : $decoded;

        if (!is_array($postings) || array_values($postings) !== $postings) {
            throw new JobBoardUnavailableException('応答が求人の一覧の JSON ではありません。');
        }

        return array_map(function ($posting) use ($type) {
            return $this->posting($type, $posting);
        }, $postings);
    }

    /**
     * @param string $type
     * @param string $endpoint
     * @return void
     * @throws JobBoardUnavailableException 種別が未対応の場合と、許可していない URL の場合
     */
    private function assertAllowed(string $type, string $endpoint): void
    {
        $hosts = config("job_sources.allowed_hosts.{$type}");
        if (!isset(self::KEPT_KEYS[$type]) || !is_array($hosts)) {
            throw new JobBoardUnavailableException('対応していない取得元の種別です。');
        }

        if (!preg_match(self::ENDPOINT_PATTERN, $endpoint, $matches) || !in_array($matches[1], $hosts, true)) {
            throw new JobBoardUnavailableException('許可していない URL です。https と、許可したホストだけを指定できます。');
        }
    }

    /**
     * 間隔を空けて取得し、一時的な失敗は待ち時間を倍にしながら送り直す。
     *
     * @param string $endpoint
     * @return string 応答の本文
     * @throws JobBoardUnavailableException 取得できない場合
     */
    private function download(string $endpoint): string
    {
        $retries = 0;

        while (true) {
            $this->waitForInterval();

            try {
                return $this->request($endpoint);
            } catch (RetryableJobBoardException $e) {
                if ($retries >= self::MAX_RETRIES) {
                    throw $e;
                }
            } finally {
                $this->lastRequestEndedAt = microtime(true);
            }

            ($this->sleep)(self::FIRST_BACKOFF_SECONDS * 2 ** $retries);
            $retries++;
            /** 待ち時間は間隔より長いため、続けて間隔を待たない */
            $this->lastRequestEndedAt = null;
        }
    }

    /**
     * @return void
     */
    private function waitForInterval(): void
    {
        if ($this->lastRequestEndedAt === null) {
            return;
        }

        $remaining = self::INTERVAL_SECONDS - (microtime(true) - $this->lastRequestEndedAt);
        if ($remaining > 0) {
            ($this->sleep)($remaining);
        }
    }

    /**
     * 上限を超えた応答を読み込まないように、少しずつ読む。
     * ストリームでは timeout が読み込み1回ごとになるため、全体の時間もここで確かめる。
     * リダイレクトは、許可していないホストへ移れるため追わない。
     *
     * @param string $endpoint
     * @return string 応答の本文
     * @throws RetryableJobBoardException 接続できない、429、5xx、時間がかかりすぎる場合
     * @throws JobBoardUnavailableException それ以外の 200 以外と、大きすぎる場合
     */
    private function request(string $endpoint): string
    {
        $deadline = microtime(true) + self::TIMEOUT_SECONDS;

        try {
            $response = Http::withUserAgent(self::USER_AGENT)
                ->accept('application/json')
                ->timeout(self::TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->withOptions(['stream' => true])
                ->get($endpoint);

            $status = $response->status();
            if ($status !== 200) {
                $message = "取得元がエラーを返しました（HTTP {$status}）。";

                throw $status === 429 || $status >= 500
                    ? new RetryableJobBoardException($message)
                    : new JobBoardUnavailableException($message);
            }

            $stream = $response->toPsrResponse()->getBody();
            $body = '';
            while (!$stream->eof()) {
                $body .= $stream->read(self::CHUNK_BYTES);

                if (strlen($body) > self::MAX_RESPONSE_BYTES) {
                    throw new JobBoardUnavailableException('応答が大きすぎます。');
                }
                if (microtime(true) > $deadline) {
                    throw new RetryableJobBoardException('応答の読み込みが時間内に終わりませんでした。');
                }
            }
        } catch (JobBoardUnavailableException $e) {
            throw $e;
        } catch (ConnectionException | RuntimeException $e) {
            throw new RetryableJobBoardException('取得元に接続できないか、応答を読み込めませんでした。', 0, $e);
        }

        return $body;
    }

    /**
     * @param string $type
     * @param mixed $posting 応答の求人1件
     * @return array{external_id: string, url: string, content: string, raw_payload: string}|null
     */
    private function posting(string $type, $posting): ?array
    {
        if (!is_array($posting)) {
            return null;
        }

        /** 項目を絞るのと連絡先を伏せるのは、ほかの処理より先に行う */
        $posting = $this->redact(array_intersect_key($posting, array_flip(self::KEPT_KEYS[$type])));
        $isGreenhouse = $type === 'greenhouse';
        $externalId = $this->externalId($posting['id'] ?? null);
        $url = $this->url($posting[$isGreenhouse ? 'absolute_url' : 'hostedUrl'] ?? null);
        $title = $posting[$isGreenhouse ? 'title' : 'text'] ?? null;
        if ($externalId === null || $url === null || !is_string($title) || trim($title) === '') {
            return null;
        }

        $body = $isGreenhouse ? $this->greenhouseBody($posting) : $this->leverBody($posting);
        $raw = json_encode($posting, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($raw === false) {
            return null;
        }

        return [
            'external_id' => $externalId,
            'url' => $url,
            /** 翻訳バッチが読む原文。不審な内容の検知はバッチが行うため、ここでは取り除かない */
            /** Greenhouse の本文は文字参照を戻すと連絡先が現れ得るため、もう一度伏せる */
            'content' => mb_strcut($this->redact('<h1>' . htmlspecialchars($title) . "</h1>\n" . $body), 0, self::MAX_TEXT_BYTES, 'UTF-8'),
            'raw_payload' => $raw,
        ];
    }

    /**
     * 個人の連絡先を伏せる。本文中の担当者の名前は、機械では見分けられないため残る。
     *
     * @param mixed $value
     * @return mixed 文字列と、配列の中の文字列を伏せた値
     */
    private function redact($value)
    {
        if (is_array($value)) {
            return array_map(function ($item) {
                return $this->redact($item);
            }, $value);
        }

        if (!is_string($value)) {
            return $value;
        }

        /** 正規表現が失敗した場合は、伏せていない値を残さない */
        return preg_replace(self::CONTACT_PATTERNS, self::REDACTED, $value) ?? self::REDACTED;
    }

    /**
     * @param array<string, mixed> $posting
     * @return string Greenhouse の本文は、HTML が文字参照にされて返るため戻す
     */
    private function greenhouseBody(array $posting): string
    {
        return html_entity_decode($this->string($posting['content'] ?? null), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Lever の本文は、説明、見出しごとの一覧、補足に分かれている。
     *
     * @param array<string, mixed> $posting
     * @return string
     */
    private function leverBody(array $posting): string
    {
        $parts = [$this->string($posting['description'] ?? null)];

        foreach (is_array($posting['lists'] ?? null) ? $posting['lists'] : [] as $list) {
            if (is_array($list)) {
                $parts[] = '<h2>' . $this->string($list['text'] ?? null) . '</h2><ul>' . $this->string($list['content'] ?? null) . '</ul>';
            }
        }

        $parts[] = $this->string($posting['additional'] ?? null);

        return implode("\n", array_filter($parts, 'strlen'));
    }

    /**
     * @param mixed $value
     * @return string 文字列でない場合は空
     */
    private function string($value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * @param mixed $value
     * @return string|null 整数か、英数字とハイフンとアンダースコアだけの 100 文字以内の文字列でない場合は null
     */
    private function externalId($value): ?string
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }

        return preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', (string) $value) ? (string) $value : null;
    }

    /**
     * 会員の画面でリンクになる値のため、http と https 以外は受け付けない。
     *
     * @param mixed $value
     * @return string|null
     */
    private function url($value): ?string
    {
        if (!is_string($value) || mb_strlen($value) > self::MAX_URL_LENGTH) {
            return null;
        }

        return preg_match('#\Ahttps?://[^\s\p{C}"\'<>]+\z#iu', $value) ? $value : null;
    }
}
