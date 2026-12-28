<?php

namespace App\Infrastructure\Services;

use App\Domain\Services\JobBoardClientInterface;
use App\Domain\Services\JobBoardUnavailableException;
use Generator;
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
     * 残す項目。入れ子も含めて、ここにないキーは捨てる。採用企業が自由に定義する metadata などは、担当者名が入り得る。
     * true は文字列、数値、真偽値、null。'*' は配列の各要素。
     */
    private const KEPT_FIELDS = [
        'greenhouse' => [
            'id' => true, 'title' => true, 'absolute_url' => true, 'content' => true, 'company_name' => true,
            'language' => true, 'updated_at' => true, 'first_published' => true, 'application_deadline' => true,
            'location' => ['name' => true],
            'departments' => ['*' => ['id' => true, 'name' => true, 'child_ids' => ['*' => true], 'parent_id' => true]],
            'offices' => ['*' => ['id' => true, 'name' => true, 'location' => true, 'child_ids' => ['*' => true], 'parent_id' => true]],
        ],
        'lever' => [
            'id' => true, 'text' => true, 'hostedUrl' => true, 'applyUrl' => true, 'createdAt' => true, 'country' => true,
            'workplaceType' => true, 'salaryDescription' => true, 'salaryDescriptionPlain' => true,
            'description' => true, 'descriptionPlain' => true, 'descriptionBody' => true, 'descriptionBodyPlain' => true,
            'opening' => true, 'openingPlain' => true, 'additional' => true, 'additionalPlain' => true,
            'categories' => ['commitment' => true, 'department' => true, 'location' => true, 'team' => true, 'allLocations' => ['*' => true]],
            'salaryRange' => ['currency' => true, 'interval' => true, 'min' => true, 'max' => true],
            'lists' => ['*' => ['text' => true, 'content' => true]],
        ],
    ];

    /**
     * 展開した後の応答の上限。全件を1回で返す API のため、本文を含む大きな一覧が収まる大きさにする。
     */
    private const MAX_RESPONSE_BYTES = 10 * 1024 * 1024;

    /**
     * 求人1件の上限。要素ごとに json_decode するため、1件が配列になったときの大きさをここで抑える。
     */
    private const MAX_POSTING_BYTES = 256 * 1024;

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
     * @var JsonArrayReader
     */
    private $reader;

    /**
     * @var ContactRedactor
     */
    private $redactor;

    /**
     * @param callable|null $sleep 秒数を受け取って待つ処理。テストで実際に待たないために差し替える
     */
    public function __construct($sleep = null)
    {
        $this->sleep = $sleep ?? function (float $seconds) {
            usleep((int) ($seconds * 1000000));
        };
        $this->reader = new JsonArrayReader();
        $this->redactor = new ContactRedactor();
    }

    /**
     * @param string $type 取得元の種別
     * @param string $endpoint 取得元の URL
     * @return iterable 求人を1件ずつ返す。保存できる形でない求人は null。
     *     要素は array{external_id: string, url: string, content: string, raw_payload: string}|null
     * @throws JobBoardUnavailableException 許可していない URL の場合と、取得できない場合。
     *     応答が途中で壊れている場合は、読み進めた所で投げる
     */
    public function fetch(string $type, string $endpoint): iterable
    {
        $this->assertAllowed($type, $endpoint);

        $body = $this->download($endpoint);
        $start = $this->reader->open($body, $type === 'greenhouse' ? 'jobs' : null);

        return $this->postings($type, $body, $start);
    }

    /**
     * 全件を配列にするとメモリの上限を超え得るため、1件ずつ変換して返す。
     *
     * @param string $type
     * @param string $body
     * @param int $start
     * @return Generator
     * @throws JobBoardUnavailableException 配列として読めない場合
     */
    private function postings(string $type, string $body, int $start): Generator
    {
        foreach ($this->reader->elements($body, $start, self::MAX_POSTING_BYTES) as $element) {
            yield $element === null ? null : $this->posting($type, json_decode($element, true, self::MAX_JSON_DEPTH));
        }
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
        if (!isset(self::KEPT_FIELDS[$type]) || !is_array($hosts)) {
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
     * cURL の timeout は転送全体にかかり、ヘッダーや本文を少しずつ返す相手も打ち切る。
     * リダイレクトは、許可していないホストへ移れるため追わない。
     *
     * @param string $endpoint
     * @return string 応答の本文
     * @throws RetryableJobBoardException 接続できない、時間内に終わらない、429、5xx の場合
     * @throws JobBoardUnavailableException それ以外の 200 以外と、大きすぎる場合
     */
    private function request(string $endpoint): string
    {
        $stream = ResponseBuffer::open(self::MAX_RESPONSE_BYTES);
        $buffer = ResponseBuffer::of($stream);

        try {
            $status = Http::withUserAgent(self::USER_AGENT)
                ->accept('application/json')
                ->timeout(self::TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->withOptions(['sink' => $stream])
                ->get($endpoint)
                ->status();
        } catch (ConnectionException | RuntimeException $e) {
            /** 上限を超えて打ち切った場合も例外になるが、送り直しても同じになる */
            if ($buffer->overflowed()) {
                throw new JobBoardUnavailableException('応答が大きすぎます。', 0, $e);
            }

            throw new RetryableJobBoardException('取得元に接続できないか、応答が時間内に終わりませんでした。', 0, $e);
        }

        if ($buffer->overflowed()) {
            throw new JobBoardUnavailableException('応答が大きすぎます。');
        }

        if ($status !== 200) {
            $message = "取得元がエラーを返しました（HTTP {$status}）。";

            throw $status === 429 || $status >= 500
                ? new RetryableJobBoardException($message)
                : new JobBoardUnavailableException($message);
        }

        return $buffer->body();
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
        $posting = $this->redact($this->keep($posting, self::KEPT_FIELDS[$type]));
        $isGreenhouse = $type === 'greenhouse';
        $externalId = $this->externalId($posting['id'] ?? null);
        $url = $this->url($posting[$isGreenhouse ? 'absolute_url' : 'hostedUrl'] ?? null);
        $title = $posting[$isGreenhouse ? 'title' : 'text'] ?? null;
        /** 連絡先を含んでいた URL は、置き換えると原典を指さなくなる */
        if ($externalId === null || $url === null || strpos($url, ContactRedactor::REDACTED) !== false || !is_string($title) || trim($title) === '') {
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
            'content' => mb_strcut($this->redactor->redact('<h1>' . htmlspecialchars($title) . "</h1>\n" . $body), 0, self::MAX_TEXT_BYTES, 'UTF-8'),
            'raw_payload' => $raw,
        ];
    }

    /**
     * @param mixed $value
     * @param array|bool $fields KEPT_FIELDS の形の指定
     * @return mixed 指定した項目だけを残した値。型が指定と違う場合は null
     */
    private function keep($value, $fields)
    {
        if ($fields === true) {
            return is_scalar($value) ? $value : null;
        }
        if (!is_array($value)) {
            return null;
        }

        $kept = [];
        foreach ($value as $key => $item) {
            $field = $fields['*'] ?? $fields[$key] ?? null;
            if ($field !== null) {
                $kept[$key] = $this->keep($item, $field);
            }
        }

        return isset($fields['*']) ? array_values($kept) : $kept;
    }

    /**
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

        return is_string($value) ? $this->redactor->redact($value) : $value;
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
