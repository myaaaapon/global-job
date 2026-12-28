<?php

namespace Tests\Unit;

use App\Domain\Entities\Category;
use App\Domain\Entities\Company;
use App\Domain\Entities\ContractType;
use App\Domain\Entities\Country;
use App\Domain\Entities\HtmlTag;
use App\Domain\Entities\Item;
use App\Domain\Entities\ItemTag;
use App\Domain\Entities\Job;
use App\Domain\Entities\Language;
use App\Domain\Entities\Remote;
use App\Domain\Entities\Site;
use App\Domain\Entities\Tag;
use App\Domain\Entities\User;
use App\Domain\Entities\UserStatus;
use App\Domain\Entities\UserTag;
use PHPUnit\Framework\TestCase;

/**
 * テーブル名はクラス名から決まる。クラス名を変えると参照先も変わるため、名前を固定する。
 */
class EntityTableNameTest extends TestCase
{
    /**
     * @dataProvider tableNames
     */
    public function test_table_name_matches_migration(string $entity, string $table): void
    {
        $this->assertSame($table, (new $entity())->getTable());
    }

    public function tableNames(): array
    {
        return [
            'Category' => [Category::class, 'categories'],
            'Company' => [Company::class, 'companies'],
            'ContractType' => [ContractType::class, 'contract_types'],
            'Country' => [Country::class, 'countries'],
            'HtmlTag' => [HtmlTag::class, 'html_tags'],
            'Item' => [Item::class, 'items'],
            'ItemTag' => [ItemTag::class, 'item_tags'],
            'Job' => [Job::class, 'jobs'],
            'Language' => [Language::class, 'languages'],
            'Remote' => [Remote::class, 'remotes'],
            'Site' => [Site::class, 'sites'],
            'Tag' => [Tag::class, 'tags'],
            'User' => [User::class, 'users'],
            'UserStatus' => [UserStatus::class, 'user_statuses'],
            'UserTag' => [UserTag::class, 'user_tags'],
        ];
    }
}
