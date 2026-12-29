<?php

namespace App\Services;

interface TranslatorInterface
{
    /**
     * 求人の原文を日本語に翻訳し、項目ごとに分けて返します。
     * 返す値は外部サービスが生成したもので、型も中身も保証されないため、呼び出し側で検証します。
     *
     * @param string $content 求人の原文
     * @param string[] $tagNames 選んでよいタグの名前
     * @return array<mixed>|null 同じ原文を送り直しても使える結果が見込めない場合は null
     * @throws TranslatorUnavailableException 翻訳サービスを呼び出せない場合。時間をおくか設定を直せば成功し得る
     */
    public function translate(string $content, array $tagNames): ?array;
}
