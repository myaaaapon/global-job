<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCompaniesTable extends Migration
{
    /**
     * @return void
     */
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique()->comment('会社名');
            /** 本社の国が分からない取得元があるため NULL を許す。勤務地は求人が持つ */
            $table->foreignId('country_id')->nullable()->index()->constrained()->comment('本社の国');
            $table->timestamps();
        });
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
}
