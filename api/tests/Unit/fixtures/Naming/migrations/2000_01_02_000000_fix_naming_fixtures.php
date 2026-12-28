<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 無名クラスのマイグレーションも対象になることと、適用後の状態を検査することを確かめる。
 */
return new class extends Migration {
    /**
     * @return void
     */
    public function up(): void
    {
        Schema::table('genre_authors', function (Blueprint $table) {
            $table->index('author_id');
            $table->index('genre_id');
        });
        Schema::drop('author_genre');
        Schema::rename('genre_authors', 'author_genre');
        Schema::table('authors', function (Blueprint $table) {
            $table->boolean('active')->default(false);
        });
        /** 接続名を指定しても検査の対象になる */
        Schema::connection('mysql')->create('publisher', function (Blueprint $table) {
            $table->id();
        });
    }
};
