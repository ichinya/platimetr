<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parser_runs', static function (Blueprint $table): void {
            $table->id();
            $table->string('parser_key', 100);
            $table->string('product_slug', 180);
            $table->enum('origin', ['admin', 'cli', 'schedule']);
            $table->timestamp('checked_at');
            $table->enum('status', ['baseline', 'changed', 'unchanged', 'failed']);
            $table->unsignedInteger('record_count')->nullable();
            /** Keep the original key order of the parser response for comparison and publication. */
            $table->longText('snapshot')->nullable();
            $table->json('changed_keys')->nullable();
            $table->text('error')->nullable();
            $table->text('source_url')->nullable();
            $table->text('fallback_reason')->nullable();
            $table->text('reference_url')->nullable();
            $table->json('catalog_sync')->nullable();

            $table->index(['parser_key', 'product_slug', 'id'], 'runs_by_parser');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parser_runs');
    }
};
