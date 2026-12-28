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
    public function getUntranslated(int $limit): iterable
    {
        return HtmlTag::with('job')
            ->whereDoesntHave('item')
            ->whereNull('translation_failed_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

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

    public function markFailed(int $htmlTagId, string $reason): void
    {
        HtmlTag::whereKey($htmlTagId)->update(['translation_failed_at' => now(), 'translation_failed_reason' => $reason]);
    }

    /**
     * @param int $htmlTagId
     * @param string $reason instruction_override か invisible_characters
     * @return void
     */
    public function recordSuspiciousInput(int $htmlTagId, string $reason): void
    {
        HtmlTag::whereKey($htmlTagId)->update(['suspicious_input' => $reason]);
    }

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
