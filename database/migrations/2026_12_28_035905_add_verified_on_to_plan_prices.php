<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_prices', static function (Blueprint $table): void {
            $table->date('verified_on')->nullable();
        });
        DB::table('plan_prices')->where('market', '*')->whereNull('closed_at')
            ->update(['verified_on' => DB::raw('(SELECT term.verified_on FROM plan_terms term
                WHERE term.id = plan_prices.term_id AND term.channel = plan_prices.channel
                AND term.source_id = plan_prices.source_id)')]);
    }

    public function down(): void
    {
        Schema::table('plan_prices', static function (Blueprint $table): void {
            $table->dropColumn('verified_on');
        });
    }
};
