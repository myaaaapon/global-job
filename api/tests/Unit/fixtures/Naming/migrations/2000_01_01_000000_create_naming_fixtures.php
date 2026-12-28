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
            $table->unsignedBigInteger('genre_id')->index();
            $table->unsignedBigInteger('book_id')->index();
            $table->integer('position');
        });
        /** 外部キーだけを持つ中間テーブル。違反する */
        Schema::create('links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('author_id')->index();
            $table->unsignedBigInteger('genre_id')->index();
            $table->timestamps();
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
