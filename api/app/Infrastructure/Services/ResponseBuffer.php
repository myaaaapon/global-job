<?php

namespace App\Infrastructure\Services;

use RuntimeException;

/**
 * 上限まで書き込める、応答の受け皿にするストリーム
 *
 * cURL の timeout は転送全体にかかるため stream オプションは使わず、書き込み先の側で大きさを制限する。
 * 上限を超える書き込みは受け付けないので、cURL は転送を打ち切る。展開した後の大きさで数える。
 */
class ResponseBuffer
{
    private const PROTOCOL = 'job-board-response';

    /**
     * @var resource|null PHP がストリームのコンテキストを設定する
     */
    public $context;

    /**
     * @var string
     */
    private $body = '';

    /**
     * @var int
     */
    private $position = 0;

    /**
     * @var int
     */
    private $limit = 0;

    /**
     * @var bool
     */
    private $overflowed = false;

    /**
     * @param int $limit 上限のバイト数
     * @return resource
     * @throws RuntimeException ストリームを開けない場合
     */
    public static function open(int $limit)
    {
        if (!in_array(self::PROTOCOL, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::PROTOCOL, self::class);
        }

        $context = stream_context_create([self::PROTOCOL => ['limit' => $limit]]);
        $stream = fopen(self::PROTOCOL . '://body', 'w+', false, $context);
        if ($stream === false) {
            throw new RuntimeException('応答の受け皿を作れません。');
        }

        return $stream;
    }

    /**
     * @param resource $stream open() が返したストリーム
     * @return self
     */
    public static function of($stream): self
    {
        return stream_get_meta_data($stream)['wrapper_data'];
    }

    public function body(): string
    {
        return $this->body;
    }

    public function overflowed(): bool
    {
        return $this->overflowed;
    }

    public function stream_open(string $path, string $mode): bool
    {
        $this->limit = stream_context_get_options($this->context)[self::PROTOCOL]['limit'];

        return true;
    }

    public function stream_write(string $data): int
    {
        if (strlen($this->body) + strlen($data) > $this->limit) {
            $this->overflowed = true;

            return 0;
        }
        $this->body .= $data;
        $this->position = strlen($this->body);

        return strlen($data);
    }

    public function stream_read(int $count): string
    {
        $data = (string) substr($this->body, $this->position, $count);
        $this->position += strlen($data);

        return $data;
    }

    public function stream_eof(): bool
    {
        return $this->position >= strlen($this->body);
    }

    public function stream_tell(): int
    {
        return $this->position;
    }

    public function stream_seek(int $offset, int $whence = SEEK_SET): bool
    {
        $base = [SEEK_SET => 0, SEEK_CUR => $this->position, SEEK_END => strlen($this->body)][$whence];
        if ($base + $offset < 0) {
            return false;
        }
        $this->position = $base + $offset;

        return true;
    }

    /**
     * @return array<string, int>
     */
    public function stream_stat(): array
    {
        return ['size' => strlen($this->body)];
    }
}
