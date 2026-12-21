<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_prices', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('term_id')->constrained('plan_terms')->cascadeOnDelete();
            $table->string('market', 32)->default('*');
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->string('price_type', 12)->storedAs(
                "case when amount_minor is null then 'topup' when amount_minor = 0 then 'free' else 'fixed' end"
            );
            $table->enum('tax_mode', ['included', 'excluded', 'unknown'])->default('unknown');
            $table->foreignId('source_id')->constrained();
            $table->enum('channel', ['manual', 'feed']);
            $table->timestamp('observed_at');
            $table->timestamp('checked_at');
            $table->timestamp('closed_at')->nullable();

            $table->unsignedTinyInteger('open_key')->virtualAs('if(closed_at is null, 1, null)');
            $table->unique(['term_id', 'market', 'currency', 'channel', 'open_key'], 'one_open_plan_price');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_prices');
    }
};
