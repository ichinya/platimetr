<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_providers', static function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 190)->unique();
            $table->string('name', 255);
            $table->text('url')->nullable();
            $table->text('wallet_operator')->nullable();
            $table->string('wallet_country', 100)->nullable();
            $table->json('verification_details')->nullable();
            $table->boolean('is_published')->default(false);
            $table->json('profile')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_providers');
    }
};
