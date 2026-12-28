<?php

namespace App\Infrastructure\Services;

/**
 * 文章の中のメールアドレス、tel: のリンク、+ で始まる電話番号を伏せる。
 *
 * 表記を読み替えた写しで位置を探し、元の文章のその範囲だけを置き換える。
 * 伏せる範囲の外は、原文のまま残る。
 * 担当者の名前、国内形式の電話番号、at や dot への言い換え、@ の前後の空白や改行、
 * div などの要素をまたぐ形は対象にならない。
 */
class ContactRedactor
{
    public const REDACTED = '[削除]';

    /**
     * 文字参照を戻す回数。何重にも符号化された本文があるため、1回では足りない。
     */
    private const ENTITY_PASSES = 5;

    private const ENTITY_PATTERN = '/&(?:#[0-9]{1,7}|#[xX][0-9a-fA-F]{1,6}|[A-Za-z][A-Za-z0-9]{1,31});/';

    /**
     * コメントと、語の途中に置ける要素のタグ。閉じていないコメントが並んでも計算が膨らまないようにする。
     */
    private const INLINE_MARKUP_PATTERN = '/<!--(?:[^-<]++|-(?!->)|<(?!!--))*+-->|<\/?(?:a|abbr|b|bdi|bdo|big|code|em|font|i|mark|small|span|strong|sub|sup|u|wbr)(?![A-Za-z0-9])[^<>]*+>/i';

    /**
     * 読み替える対象の文字。% 符号化、制御文字、ASCII 以外の文字。
     */
    private const CHARACTER_PATTERN = '/%[0-9A-Fa-f]{2}|[^\x20-\x7E]/u';

    /**
     * 画面に現れない文字
     */
    private const INVISIBLE_PATTERN = '/\A(?![\t\n\r])[\p{Cc}\p{Cf}\x{034F}\x{115F}\x{1160}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}]\z/u';

    /**
     * 画像のファイル名の @2x は対象にしない。長い文字列で計算が膨らまないように、語の途中から調べ直さない。
     */
    private const CONTACT_PATTERNS = [
        '/(?<![\p{Latin}\p{N}._%+-])[\p{Latin}\p{N}._%+-]++@(?!\d++x\.)(?:[\p{L}\p{N}-]++\.)+\p{L}{2,}/u',
        '/(?<=tel:) *+\+?[0-9(][0-9().\/ -]*+/i',
        '/(?<![A-Za-z0-9])\+ ?\(?\d(?:[ ().\/-]{0,6}\d){6,14}(?!\d)/',
    ];

    /**
     * @param string $text
     * @return string 連絡先を置き換えた文章。調べられない場合は、全体を置き換える
     */
    public function redact(string $text): string
    {
        $view = $text;
        $stages = [];
        $ranges = [];

        for ($i = 0; $i < self::ENTITY_PASSES; $i++) {
            $view = $this->rewrite($view, self::ENTITY_PATTERN, function (string $entity) {
                return html_entity_decode($entity, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }, $stages);
        }

        /** 属性の中の連絡先はタグを外すと消え、タグで分断した連絡先は外さないと見つからないため、両方を調べる */
        foreach ([false, true] as $withoutMarkup) {
            $variant = $view;
            $variantStages = $stages;
            if ($withoutMarkup) {
                $variant = $this->rewrite($variant, self::INLINE_MARKUP_PATTERN, function () {
                    return '';
                }, $variantStages);
            }
            $variant = $this->rewrite($variant, self::CHARACTER_PATTERN, function (string $character) {
                return $this->plain($character);
            }, $variantStages);

            if ($variant === null) {
                return self::REDACTED;
            }

            foreach (self::CONTACT_PATTERNS as $pattern) {
                if (preg_match_all($pattern, $variant, $matches, PREG_OFFSET_CAPTURE) === false) {
                    return self::REDACTED;
                }
                foreach ($matches[0] as [$match, $offset]) {
                    $ranges[] = $this->originalRange($offset, $offset + strlen($match), $variantStages);
                }
            }
        }

        return $this->replace($text, $ranges);
    }

    /**
     * 置き換えながら、後で元の位置に戻せるように、置き換えた範囲を残す。
     *
     * @param string|null $text
     * @param string $pattern
     * @param callable $replacer 一致した文字列を受け取り、読み替えた文字列を返す
     * @param array<int, array<int, int[]>> $stages 段階ごとの [新しい位置, 新しい長さ, 元の位置, 元の長さ] の一覧に、今回の分を足す
     * @return string|null 正規表現が失敗した場合は null
     */
    private function rewrite(?string $text, string $pattern, callable $replacer, array &$stages): ?string
    {
        if ($text === null) {
            return null;
        }

        $edits = [];
        $shift = 0;
        $result = preg_replace_callback($pattern, function (array $match) use ($replacer, &$edits, &$shift) {
            $original = (string) $match[0][0];
            $offset = (int) $match[0][1];
            $replacement = $replacer($original);
            if ($replacement !== $original) {
                $edits[] = [$offset + $shift, strlen($replacement), $offset, strlen($original)];
                $shift += strlen($replacement) - strlen($original);
            }

            return $replacement;
        }, $text, -1, $count, PREG_OFFSET_CAPTURE);
        $stages[] = $edits;

        return $result;
    }

    /**
     * @param string $character 1文字か、% 符号化の1バイト
     * @return string 連絡先を探すための形
     */
    private function plain(string $character): string
    {
        if (strlen($character) === 3 && $character[0] === '%') {
            $byte = hexdec(substr($character, 1));

            return $byte >= 0x20 && $byte <= 0x7E ? chr($byte) : $character;
        }
        if (preg_match(self::INVISIBLE_PATTERN, $character)) {
            return '';
        }
        if (preg_match('/\A[\s\p{Z}]\z/u', $character)) {
            return ' ';
        }
        if (preg_match('/\A[\p{Pd}\x{2212}]\z/u', $character)) {
            return '-';
        }

        return mb_convert_kana($character, 'a', 'UTF-8');
    }

    /**
     * @param int $start
     * @param int $end
     * @param array<int, array<int, int[]>> $stages
     * @return int[] 元の文章での開始と終了の位置
     */
    private function originalRange(int $start, int $end, array $stages): array
    {
        foreach (array_reverse($stages) as $edits) {
            $start = $this->originalOffset($start, $edits, false);
            $end = $this->originalOffset($end, $edits, true);
        }

        return [$start, $end];
    }

    /**
     * @param int $offset
     * @param array<int, int[]> $edits 位置の順に並ぶ
     * @param bool $isEnd 範囲の終了の位置の場合は true
     * @return int
     */
    private function originalOffset(int $offset, array $edits, bool $isEnd): int
    {
        /** offset より前にある最後の置き換えを二分探索する */
        $low = 0;
        $high = count($edits);
        while ($low < $high) {
            $middle = ($low + $high) >> 1;
            $position = $edits[$middle][0];
            if ($position < $offset || (!$isEnd && $position === $offset)) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }
        if ($low === 0) {
            return $offset;
        }

        [$position, $length, $originalPosition, $originalLength] = $edits[$low - 1];
        if ($offset >= $position + $length) {
            return $originalPosition + $originalLength + $offset - $position - $length;
        }

        return $isEnd ? $originalPosition + $originalLength : $originalPosition;
    }

    /**
     * @param string $text
     * @param array<int, int[]> $ranges 開始と終了の位置の一覧。重なってよい
     * @return string
     */
    private function replace(string $text, array $ranges): string
    {
        sort($ranges);
        $result = '';
        $copied = 0;
        foreach ($ranges as [$start, $end]) {
            if ($start >= $copied) {
                $result .= substr($text, $copied, $start - $copied) . self::REDACTED;
            }
            $copied = max($copied, $end);
        }

        return $result . substr($text, $copied);
    }
}
