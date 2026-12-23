<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_plans', static function (Blueprint $table): void {
            $table->boolean('verification_required')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('card_plans', static function (Blueprint $table): void {
            $table->dropColumn('verification_required');
        });
    }
};
