<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_limits', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('card_plan_id')->constrained();
            $table->string('operation', 64);
            $table->string('method', 64)->default('*');
            $table->enum('period', ['operation', 'day', 'month']);
            $table->string('currency', 3);
            $table->unsignedBigInteger('minimum_minor')->nullable();
            $table->unsignedBigInteger('maximum_minor')->nullable();
            $table->boolean('unlimited')->default(false);
            $table->foreignId('source_id')->constrained();
            $table->string('checked_at', 19);

            $table->unique(['card_plan_id', 'operation', 'method', 'period', 'currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_limits');
    }
};
