<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_payment_methods', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->string('method', 64);
            $table->string('currency', 3);
            $table->integer('fee_bps')->default(0);
            $table->unsignedBigInteger('fixed_minor')->default(0);
            $table->boolean('is_estimate');
            $table->foreignId('source_id')->constrained();
            $table->timestamp('observed_at');
            $table->timestamp('closed_at')->nullable();

            $table->unsignedTinyInteger('open_key')->virtualAs('if(closed_at is null, 1, null)');
            $table->unique(['merchant_id', 'method', 'currency', 'open_key'], 'one_open_payment_method');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_payment_methods');
    }
};
