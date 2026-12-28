<?php

namespace App\Infrastructure\Services;

use App\Domain\Services\JobBoardUnavailableException;
use Generator;

/**
 * JSON の配列を、要素の文字列に1つずつ分ける。
 *
 * 全体を json_decode すると、数 MB の応答でも PHP の配列がメモリの上限を超えるため、要素ごとに読めるようにする。
 * 要素の中身の検証は、呼び出し側の json_decode で行う。
 */
class JsonArrayReader
{
    private const SPACES = " \t\r\n";

    /**
     * 配列の最初の要素を探す。
     *
     * @param string $json
     * @param string|null $key 配列を持つ最上位のキー。最上位が配列の場合は null
     * @return int 配列の [ の次の位置
     * @throws JobBoardUnavailableException 配列がない場合
     */
    public function open(string $json, ?string $key): int
    {
        $position = $this->skipSpaces($json, 0);

        if ($key !== null) {
            $position = $this->skipSpaces($json, $this->expect($json, $position, '{'));
            while (true) {
                $end = $this->end($json, $position);
                $name = json_decode(substr($json, $position, $end - $position));
                $position = $this->skipSpaces($json, $this->expect($json, $this->skipSpaces($json, $end), ':'));
                if ($name === $key) {
                    break;
                }
                $position = $this->skipSpaces($json, $this->end($json, $position));
                $position = $this->skipSpaces($json, $this->expect($json, $position, ','));
            }
        }

        return $this->expect($json, $position, '[');
    }

    /**
     * @param string $json
     * @param int $position open() が返した位置
     * @param int $maxBytes 1要素の上限
     * @return Generator 要素の JSON の文字列。上限を超える要素は null
     * @throws JobBoardUnavailableException 途中で切れているなど、配列として読めない場合
     */
    public function elements(string $json, int $position, int $maxBytes): Generator
    {
        $position = $this->skipSpaces($json, $position);
        if (($json[$position] ?? '') === ']') {
            return;
        }

        while (true) {
            $end = $this->end($json, $position);
            yield $end - $position > $maxBytes ? null : substr($json, $position, $end - $position);

            $position = $this->skipSpaces($json, $end);
            if (($json[$position] ?? '') === ']') {
                return;
            }
            $position = $this->skipSpaces($json, $this->expect($json, $position, ','));
        }
    }

    /**
     * @param string $json
     * @param int $start 値の先頭の位置
     * @return int 値の次の位置
     * @throws JobBoardUnavailableException 値がないか、閉じていない場合
     */
    private function end(string $json, int $start): int
    {
        $length = strlen($json);
        $first = $json[$start] ?? '';

        if ($first === '"') {
            return $this->stringEnd($json, $start);
        }

        if ($first !== '{' && $first !== '[') {
            $end = $start + strcspn($json, ',:]}' . self::SPACES, $start);
            if ($end === $start) {
                throw $this->invalid();
            }

            return $end;
        }

        $depth = 0;
        $position = $start;
        while ($position < $length) {
            $character = $json[$position];
            if ($character === '"') {
                $position = $this->stringEnd($json, $position);
            } else {
                $depth += $character === '{' || $character === '[' ? 1 : -1;
                $position++;
                if ($depth === 0) {
                    return $position;
                }
            }
            $position += strcspn($json, '"{}[]', $position);
        }

        throw $this->invalid();
    }

    /**
     * @param string $json
     * @param int $start 開きの引用符の位置
     * @return int 閉じの引用符の次の位置
     * @throws JobBoardUnavailableException 閉じていない場合
     */
    private function stringEnd(string $json, int $start): int
    {
        $length = strlen($json);
        $position = $start + 1;
        while ($position < $length) {
            $position += strcspn($json, '"\\', $position);
            if (($json[$position] ?? '') === '"') {
                return $position + 1;
            }
            $position += 2;
        }

        throw $this->invalid();
    }

    private function skipSpaces(string $json, int $position): int
    {
        return $position + ($position < strlen($json) ? strspn($json, self::SPACES, $position) : 0);
    }

    /**
     * @param string $json
     * @param int $position
     * @param string $character
     * @return int 次の位置
     * @throws JobBoardUnavailableException 指定した文字でない場合
     */
    private function expect(string $json, int $position, string $character): int
    {
        if (($json[$position] ?? '') !== $character) {
            throw $this->invalid();
        }

        return $position + 1;
    }

    private function invalid(): JobBoardUnavailableException
    {
        return new JobBoardUnavailableException('応答が求人の一覧の JSON ではありません。');
    }
}
