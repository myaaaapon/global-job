<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateJobPostingLocationsTable extends Migration
{
    /**
     * @return void
     */
    public function up(): void
    {
        Schema::create('job_posting_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->index()->constrained()->cascadeOnDelete();
            /** 表記からコードに変換できないことがあるため、コードと座標は NULL を許し、元の表記を必ず残す */
            $table->char('country_code', 2)->collation('utf8mb4_bin')->nullable()->index()->comment('ISO 3166-1 alpha-2');
            $table->string('subdivision_code', 6)->collation('utf8mb4_bin')->nullable()->index()->comment('ISO 3166-2');
            /** 市区町村には国際標準のコードがない */
            $table->string('city_name')->nullable()->comment('市区町村名');
            $table->decimal('latitude', 10, 7)->nullable()->comment('緯度');
            $table->decimal('longitude', 10, 7)->nullable()->comment('経度');
            $table->string('raw_location')->comment('取得元の勤務地の表記');
            $table->timestamps();
        });
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('job_posting_locations');
    }
}
