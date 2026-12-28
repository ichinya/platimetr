<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_payment_methods', static function (Blueprint $table): void {
            $table->enum('fee_basis', ['base', 'total'])->default('base');
        });
    }

    public function down(): void
    {
        Schema::table('merchant_payment_methods', static function (Blueprint $table): void {
            $table->dropColumn('fee_basis');
        });
    }
};
