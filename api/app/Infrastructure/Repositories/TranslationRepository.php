<?php

namespace App\Infrastructure\Repositories;

use App\Domain\Entities\Category;
use App\Domain\Entities\Company;
use App\Domain\Entities\ContractType;
use App\Domain\Entities\Country;
use App\Domain\Entities\HtmlTag;
use App\Domain\Entities\Item;
use App\Domain\Entities\ItemTag;
use App\Domain\Entities\Remote;
use App\Domain\Entities\Tag;
use App\Domain\Repositories\TranslationRepositoryInterface;
use Illuminate\Support\Facades\DB;

class TranslationRepository implements TranslationRepositoryInterface
{
    /**
     * アイテムがなく、翻訳の失敗も記録されていない HTML タグを、求人とあわせて古い順に取得します。
     *
     * @param int $limit 取得する件数の上限
     * @return iterable HtmlTag の一覧
     */
    public function getUntranslated(int $limit): iterable
    {
        return HtmlTag::with('job')
            ->whereDoesntHave('item')
            ->whereNull('translation_failed_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * 翻訳結果を1つのトランザクションで保存します。対象にアイテムがすでにある場合は何もしません。
     *
     * @param int $htmlTagId
     * @param array<string, mixed> $translation 検証済みの翻訳結果
     * @return void
     */
    public function save(int $htmlTagId, array $translation): void
    {
        DB::transaction(function () use ($htmlTagId, $translation) {
            /** 手動実行が重なってもアイテムが重複しないように、対象の行をロックしてから確かめる */
            $htmlTag = HtmlTag::lockForUpdate()->findOrFail($htmlTagId);
            if ($htmlTag->item()->exists()) {
                return;
            }

            $item = Item::create([
                'html_tag_id' => $htmlTag->id,
                'title' => $translation['title'],
                'body' => $translation['body'],
                'company_id' => $this->findOrCreateCompany($translation)->id,
                'price' => $translation['price'],
                'category_id' => Category::firstOrCreate(['name' => $translation['category_name']])->id,
                'contract_type_id' => ContractType::firstOrCreate(['name' => $translation['contract_type_name']])->id,
                'remote_id' => Remote::firstOrCreate(['name' => $translation['remote_name']])->id,
                'published_at' => $translation['published_at'],
                'image_url' => $translation['image_url'],
            ]);

            /** 再試行で成功した行に、前回の失敗の理由を残さない */
            $htmlTag->newQuery()->whereKey($htmlTag->id)->update(['translation_failed_reason' => null]);

            foreach ($translation['tags'] as $name) {
                /** DB の照合順序では大文字と小文字の違う名前が同じタグになるため、firstOrCreate で重複を防ぐ */
                ItemTag::firstOrCreate([
                    'item_id' => $item->id,
                    'tag_id' => Tag::firstOrCreate(['name' => $name])->id,
                ]);
            }
        });
    }

    /**
     * 翻訳の失敗を日時と理由で記録します。
     *
     * @param int $htmlTagId
     * @param string $reason 失敗の理由を表す識別子
     * @return void
     */
    public function markFailed(int $htmlTagId, string $reason): void
    {
        HtmlTag::whereKey($htmlTagId)->update(['translation_failed_at' => now(), 'translation_failed_reason' => $reason]);
    }

    /**
     * 原文に不審な内容を検知したことを記録します。
     */
    public function recordSuspiciousInput(int $htmlTagId, string $reason): void
    {
        HtmlTag::whereKey($htmlTagId)->update(['suspicious_input' => $reason]);
    }

    /**
     * 会社が名前で登録されているかを返します。
     *
     * @param string $name 会社名
     * @return bool
     */
    public function companyExists(string $name): bool
    {
        return Company::where('name', $name)->exists();
    }

    /**
     * 会社を名前で引き、なければ国とともに登録します。登録済みの会社は上書きしません。
     *
     * @param array $translation
     * @return Company
     */
    private function findOrCreateCompany(array $translation): Company
    {
        $company = Company::where('name', $translation['company_name'])->first();
        if ($company) {
            return $company;
        }

        return Company::create([
            'name' => $translation['company_name'],
            'address' => $translation['company_address'],
            'country_id' => Country::firstOrCreate(['name' => $translation['company_country_name']])->id,
        ]);
    }
}
