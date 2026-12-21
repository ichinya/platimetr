<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_plans', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('provider_id')->constrained('card_providers');
            $table->string('slug', 190);
            $table->string('name', 255);
            $table->text('issuer')->nullable();
            $table->string('issuer_country', 100)->nullable();
            $table->string('billing_country', 100)->nullable();
            $table->string('network', 64)->nullable();
            $table->json('rules')->nullable();
            $table->string('currency', 3);
            $table->boolean('apple_pay')->nullable();
            $table->boolean('google_pay')->nullable();
            $table->unsignedInteger('validity_months')->nullable();
            $table->foreignId('source_id')->constrained();
            $table->string('checked_at', 19);
            $table->boolean('is_published')->default(false);
            $table->json('options')->nullable();
            $table->json('details')->nullable();

            $table->unique(['provider_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_plans');
    }
};
