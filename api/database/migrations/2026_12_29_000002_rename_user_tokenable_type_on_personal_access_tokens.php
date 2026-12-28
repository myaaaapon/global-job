<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * User を App\Models へ移した。発行済みのトークンには旧クラス名が文字列で残り、
 * そのトークンを送ると認証の要らない API も 500 になるため、書き換える。
 * クラスを次に移してもこのマイグレーションの意味が変わらないように、クラス名は文字列で持つ。
 */
class RenameUserTokenableTypeOnPersonalAccessTokens extends Migration
{
    private const OLD_TYPE = 'App\\Domain\\Entities\\User';

    private const NEW_TYPE = 'App\\Models\\User';

    /**
     * @return void
     */
    public function up()
    {
        $this->rename(self::OLD_TYPE, self::NEW_TYPE);
    }

    /**
     * 戻した後のコードは新しいクラス名を読めないため、移行後に発行したトークンも旧クラス名にする。
     *
     * @return void
     */
    public function down()
    {
        $this->rename(self::NEW_TYPE, self::OLD_TYPE);
    }

    private function rename(string $from, string $to): void
    {
        DB::table('personal_access_tokens')->where('tokenable_type', $from)->update(['tokenable_type' => $to]);
    }
}
