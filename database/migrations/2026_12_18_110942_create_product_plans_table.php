<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_plans', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->string('slug', 190);
            $table->string('name', 255);
            $table->integer('sort_order')->default(100);
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->unique(['product_id', 'slug']);
            $table->unique(['product_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_plans');
    }
};
