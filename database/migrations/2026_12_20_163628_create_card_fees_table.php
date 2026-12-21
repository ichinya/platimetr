<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_fees', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('card_plan_id')->constrained();
            $table->string('operation', 64);
            $table->string('method', 64)->default('*');
            $table->string('condition_code', 80)->default('standard');
            $table->enum('charge_mode', ['add', 'deduct'])->default('add');
            $table->string('currency', 3);
            $table->unsignedInteger('fee_bps')->default(0);
            $table->unsignedBigInteger('fixed_minor')->default(0);
            $table->unsignedBigInteger('minimum_fee_minor')->nullable();
            $table->foreignId('source_id')->constrained();
            $table->timestamp('observed_at');
            $table->timestamp('closed_at')->nullable();

            $table->unsignedTinyInteger('open_key')->virtualAs('if(closed_at is null, 1, null)');
            $table->unique(['card_plan_id', 'operation', 'method', 'condition_code', 'currency', 'open_key'], 'one_open_card_fee');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_fees');
    }
};
