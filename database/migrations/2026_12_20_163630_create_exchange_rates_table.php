<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained();
            $table->foreignId('card_plan_id')->nullable()->constrained();
            $table->enum('kind', ['official', 'card', 'estimate']);
            $table->string('currency', 3);
            $table->unsignedInteger('nominal');
            $table->unsignedBigInteger('rub_ten_thousandths');
            $table->string('effective_at', 19);
            $table->string('checked_at', 19);

            $table->unsignedBigInteger('plan_key')->virtualAs('coalesce(card_plan_id, 0)');
            $table->unique(['source_id', 'plan_key', 'kind', 'currency', 'effective_at'], 'unique_exchange_quote');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
