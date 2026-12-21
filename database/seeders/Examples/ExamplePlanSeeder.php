<?php

declare(strict_types=1);

namespace Database\Seeders\Examples;

use App\Domains\Services\ServiceCatalog;
use App\Models\Product;
use App\Models\Source;
use Database\Seeders\FaqSeeder;
use Illuminate\Database\Seeder;

class ExamplePlanSeeder extends Seeder
{
    public function run(ServiceCatalog $catalog): void
    {
        $catalog->initialize();
        $this->call(FaqSeeder::class);

        $suno = Product::query()->where('slug', 'suno')->firstOrFail();
        $claude = Product::query()->where('slug', 'claude')->firstOrFail();
        $pricing = Source::query()->where('name', 'Официальные тарифы Suno')->firstOrFail();
        $claudePricing = Source::query()->where('name', 'Официальные тарифы Claude')->firstOrFail();

        $suno->plans()->firstOrCreate(['name' => 'Pro'], [
            'price_cents' => 1000, 'period' => 'месяц', 'source_id' => $pricing->id,
            'note' => 'Базовая цена без налога. Если в вашем счёте есть налог, укажите полную сумму.',
            'verified_on' => '2026-12-06', 'is_published' => true,
        ]);
        if (! $claude->plans()->where('slug', 'max')->exists()) {
            $claude->plans()->firstOrCreate(['name' => 'Max'], [
                'price_cents' => 10_000, 'period' => 'месяц', 'source_id' => $claudePricing->id,
                'is_published' => true,
            ]);
        }
    }
}
