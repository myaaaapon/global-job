<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RenameUserTokenableTypeOnPersonalAccessTokens;
use Tests\TestCase;

/**
 * User のクラス名を変える前に発行したトークンが、移行後も使えることを確かめる。
 */
class RenameUserTokenableTypeMigrationTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    private const OLD_TYPE = 'App\\Domain\\Entities\\User';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createFixtures();
        require_once database_path('migrations/2026_12_29_000002_rename_user_tokenable_type_on_personal_access_tokens.php');
    }

    public function test_token_issued_with_old_class_name_is_accepted(): void
    {
        $posting = $this->createPosting(['php']);
        $headers = $this->bearer($this->createMember());
        DB::table('personal_access_tokens')->update(['tokenable_type' => self::OLD_TYPE]);

        (new RenameUserTokenableTypeOnPersonalAccessTokens())->up();

        foreach (['/api/users', '/api/jobs', "/api/jobs/{$posting->id}"] as $uri) {
            $this->assertStatusCode(200, $this->send('GET', $uri, $headers), "旧クラス名で発行したトークンで {$uri} を呼べる");
        }
    }

    public function test_down_restores_old_class_name(): void
    {
        $this->bearer($this->createMember());
        $this->assertSame(User::class, DB::table('personal_access_tokens')->value('tokenable_type'));

        (new RenameUserTokenableTypeOnPersonalAccessTokens())->down();

        $this->assertSame(self::OLD_TYPE, DB::table('personal_access_tokens')->value('tokenable_type'));
    }
}
