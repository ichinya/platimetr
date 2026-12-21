<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_terms', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id');
            $table->foreignId('plan_id');
            $table->string('slug', 190);
            $table->string('name', 255);
            $table->string('period', 80);
            $table->unsignedInteger('months');
            $table->foreignId('source_id')->constrained();
            $table->enum('channel', ['manual', 'feed'])->default('manual');
            $table->date('verified_on')->nullable();
            $table->unsignedInteger('price_cents')->nullable();
            $table->json('regional_prices')->nullable();
            $table->string('input_hash', 64)->nullable();
            $table->enum('price_type', ['fixed', 'free', 'topup']);
            $table->text('note')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->foreign(['product_id', 'plan_id'])->references(['product_id', 'id'])->on('product_plans');
            $table->unique(['product_id', 'slug']);
            $table->unique(['plan_id', 'months']);
            $table->unique(['product_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_terms');
    }
};
