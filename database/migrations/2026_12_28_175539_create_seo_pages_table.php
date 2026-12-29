<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faqs', static function (Blueprint $table): void {
            $table->string('page_path', 512)->default('/')->index();
        });

        Schema::create('seo_pages', static function (Blueprint $table): void {
            $table->string('path', 512)->primary();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('heading')->nullable();
            $table->json('blocks');
            $table->json('related');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_pages');
        Schema::table('faqs', static function (Blueprint $table): void {
            $table->dropColumn('page_path');
        });
    }
};
