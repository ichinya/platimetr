<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_aliases', static function (Blueprint $table): void {
            $table->foreignId('product_id');
            $table->foreignId('plan_id');
            $table->string('alias', 255);
            $table->string('alias_key', 255);
            $table->enum('kind', ['search', 'legacy']);

            $table->primary(['product_id', 'alias_key']);
            $table->foreign(['product_id', 'plan_id'])->references(['product_id', 'id'])->on('product_plans');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_aliases');
    }
};
