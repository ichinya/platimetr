<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_offer_prices', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->constrained('merchant_offers');
            $table->string('method', 64)->default('base');
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->foreignId('source_id')->constrained();
            $table->timestamp('observed_at');
            $table->timestamp('closed_at')->nullable();

            $table->unsignedTinyInteger('open_key')->virtualAs('if(closed_at is null, 1, null)');
            $table->unique(['offer_id', 'method', 'currency', 'open_key'], 'one_open_offer_price');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_offer_prices');
    }
};
