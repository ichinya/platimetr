<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_regions', static function (Blueprint $table): void {
            $table->string('country', 2);
            $table->string('subdivision', 16)->default('');
            $table->string('slug', 190)->unique();
            $table->string('name', 255);
            $table->string('currency', 3);

            $table->primary(['country', 'subdivision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_regions');
    }
};
