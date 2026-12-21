<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_offer_links', static function (Blueprint $table): void {
            $table->foreignId('offer_id')->constrained('merchant_offers')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('plan_id')->nullable();
            $table->enum('match_kind', ['service', 'direct', 'related']);

            $table->primary(['offer_id', 'product_id']);
            $table->foreign(['product_id', 'plan_id'])->references(['product_id', 'id'])->on('product_plans');
            $table->index(['product_id', 'plan_id', 'match_kind'], 'offers_by_product');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_offer_links');
    }
};
