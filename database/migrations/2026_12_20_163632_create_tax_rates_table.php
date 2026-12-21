<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rates', static function (Blueprint $table): void {
            $table->id();
            $table->string('country', 2);
            $table->string('subdivision', 16)->default('');
            $table->unsignedInteger('rate_ppm');
            $table->foreignId('source_id')->constrained();
            $table->dateTime('effective_from', 6);
            $table->dateTime('effective_to', 6)->nullable();

            $table->unique(['country', 'subdivision', 'effective_from']);
            $table->foreign(['country', 'subdivision'])->references(['country', 'subdivision'])->on('tax_regions');

            $table->unsignedTinyInteger('open_key')->virtualAs('if(effective_to is null, 1, null)');
            $table->unique(['country', 'subdivision', 'open_key'], 'one_open_tax_rate');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_rates');
    }
};
