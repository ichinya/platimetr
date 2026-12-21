<?php

declare(strict_types=1);

namespace Database\Seeders\Examples;

use App\Models\Product;
use App\Models\Source;
use Illuminate\Database\Seeder;

class PaymentExampleSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedMonthlyPlans(
            'chatgpt',
            'Тарифы ChatGPT и Codex',
            'https://learn.chatgpt.com/docs/pricing',
            ['Pro 200' => 20_000, 'Plus' => 2000, 'Go' => 800, 'Pro 100' => 10_000, 'Pro 500' => 50_000],
        );
        $this->seedMonthlyPlans(
            'suno',
            'Официальные тарифы Suno',
            'https://suno.com/pricing',
            ['Pro' => 1_000, 'Premier' => 3_000, 'Platinum' => 12_000],
        );
    }

    /** @param array<string, int> $prices */
    private function seedMonthlyPlans(string $slug, string $sourceName, string $sourceUrl, array $prices): void
    {
        $product = Product::query()->where('slug', $slug)->firstOrFail();
        $source = Source::firstOrCreate(['name' => $sourceName], ['url' => $sourceUrl]);
        foreach ($prices as $name => $cents) {
            $product->plans()->firstOrCreate(['name' => $name], [
                'source_id' => $source->id,
                'price_cents' => $cents,
                'period' => 'месяц',
                'note' => 'Публичная цена в USD. Проверьте сумму и налог перед оплатой.',
                'verified_on' => '2026-12-18',
                'is_published' => true,
            ]);
        }
    }
}
