<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PHPStanRulesTest が解析する、命名の規約に反する例と反しない例である。違反は意図したものである。
 */
class CreateNamingFixtures extends Migration
{
    /**
     * @return void
     */
    public function up(): void
    {
        /** テーブル名の違反 */
        Schema::create('BadCase', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('person', function (Blueprint $table) {
            $table->id();
        });

        Schema::create('authors', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('genres', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            /** 違反するカラム */
            $table->unsignedBigInteger('author_id');
            $table->unsignedBigInteger('genres_id')->index();
            $table->unsignedBigInteger('editor');
            $table->boolean('visible');
            $table->dateTime('released');
            $table->timestamp('checked')->nullable();
            $table->string('price');
            $table->text('salary_min');
            $table->char('fees', 8);
            $table->date('published_on');
            $table->timestamp('reviewed_at')->nullable();
            $table->float('rating');
            $table->double('ratio');
            $table->decimal('weight', 8, 2);
            /** 違反しないカラム */
            $table->unsignedBigInteger('publisher_id')->unique();
            $table->unsignedBigInteger('series_id');
            $table->unsignedBigInteger('volume');
            $table->index(['series_id', 'volume']);
            $table->morphs('owner');
            $table->boolean('is_public');
            $table->boolean('has_cover');
            $table->integer('cost');
            $table->string('price_currency');
            $table->string('coffee');
            $table->date('issued_on');
            $table->dateTime('archived_at')->nullable();
            $table->date('sold_on');
            $table->decimal('tax_rate', 8, 2);
            $table->float('score');
            $table->decimal('total', 8, 2);
            $table->string('legacy_price');
            $table->date('announced_on');
            $table->softDeletes();
            $table->timestamps();
            $table->foreign('editor')->references('id')->on('authors');
        });

        /** 名前が2つの外部キーに由来する中間テーブル。違反する */
        Schema::create('author_books', function (Blueprint $table) {
            $table->unsignedBigInteger('author_id')->index();
            $table->unsignedBigInteger('book_id')->index();
        });
        Schema::create('genre_book', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('genre_id')->index();
            $table->unsignedBigInteger('book_id')->index();
            $table->timestamps();
        });
        Schema::create('authors_genres', function (Blueprint $table) {
            $table->unsignedBigInteger('author_id')->index();
            $table->unsignedBigInteger('genre_id')->index();
        });

        /** 以下は改名を求めると誤りになるか、判断できないため、報告しない */
        Schema::create('items', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('item_id')->index();
            $table->integer('quantity');
        });
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->unsignedBigInteger('author_id')->index();
            $table->string('provider_id');
        });
        Schema::create('follows', function (Blueprint $table) {
            $table->unsignedBigInteger('follower_id');
            $table->unsignedBigInteger('followed_id');
        });
        Schema::create('likes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('author_id')->index();
            $table->unsignedBigInteger('item_id')->index();
            $table->timestamps();
        });
        Schema::create('genre_item', function (Blueprint $table) {
            $table->unsignedBigInteger('genre_id')->index();
            $table->unsignedBigInteger('item_id')->index();
            $table->integer('position');
        });
        Schema::create('order_book', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('book_id')->index();
            $table->integer('position');
        });
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
        });
        Schema::create('media', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('externals', function (Blueprint $table) {
            $table->id();
            /** 外部の ID は外部キーではない */
            $table->string('external_id');
            $table->string('price_id');
            $table->unsignedBigInteger('telegram_id');
            $table->unsignedBigInteger('media_id')->index();
            $table->unsignedBigInteger('analysis_id');
            /** 複合索引の2番目も索引があるとみなす */
            $table->unsignedBigInteger('item_id');
            $table->unique(['external_id', 'item_id']);
            /** 金額そのものではない */
            $table->string('price_url');
            $table->string('salary_note');
            $table->string('price_per_unit');
        });

        /** 自分のテーブル名に対応するだけの整数は、外部の番号とみなす */
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id');
        });

        /** 意図した違反は、設定で除外する */
        Schema::create('legacy_record', function (Blueprint $table) {
            $table->id();
        });

        /** 違反しない中間テーブル */
        Schema::create('author_genre', function (Blueprint $table) {
            $table->unsignedBigInteger('author_id');
            $table->unsignedBigInteger('genre_id')->index();
            $table->primary(['author_id', 'genre_id']);
        });
        /** morph の中間テーブルは複数形が規約である */
        Schema::create('taggables', function (Blueprint $table) {
            $table->unsignedBigInteger('tag_id')->index();
            $table->morphs('taggable');
        });
        /** 2つの外部キーがあっても、ほかのカラムを持つ子テーブルは中間テーブルではない */
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id')->index();
            $table->unsignedBigInteger('author_id')->index();
            $table->text('body');
        });

        /** 後のマイグレーションで直すため、報告されない */
        Schema::create('genre_authors', function (Blueprint $table) {
            $table->unsignedBigInteger('author_id');
            $table->unsignedBigInteger('genre_id');
        });
    }
}
