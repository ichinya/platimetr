<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchants', static function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 190)->unique();
            $table->string('name', 255);
            $table->string('snapshot_date', 32)->nullable();
            $table->text('url')->nullable();
            $table->boolean('is_published')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchants');
    }
};
