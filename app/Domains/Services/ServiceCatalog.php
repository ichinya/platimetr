<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Models\Product;
use App\Models\Source;
use App\Parsers\Services\ClaudeSubscriptionPricing;

final class ServiceCatalog
{
    public function initialize(): void
    {
        foreach ([
            ['suno', 'Suno', 'суно'],
            ['claude', 'Claude', 'клод, клауд'],
            ['chatgpt', 'ChatGPT', 'чатгпт, чатджипити, gpt'],
            ['gemini', 'Gemini', 'гемини, джемини, джимини, гугл гемини, google ai'],
            ['kling', 'Kling', 'клинг, kling ai, клинг аи'],
            ['runway', 'Runway', 'ранвей, ранвэй, runwayml, ранвэймл'],
            ['grok', 'Grok', 'грок'],
            ['cursor', 'Cursor', 'курсор, курсор аи'],
            ['perplexity', 'Perplexity', 'перплексити, перплексити аи'],
            ['opencode', 'OpenCode', 'опенкод, опен код, open code'],
            ['muse-ai', 'Muse AI', 'мьюз, мюз, мьюз аи, museai'],
            ['kimi', 'Kimi', 'кими'],
        ] as $index => [$slug, $name, $aliases]) {
            Product::firstOrCreate(['slug' => $slug], [
                'name' => $name, 'aliases' => $aliases, 'sort_order' => ($index + 1) * 10, 'is_published' => true,
            ]);
        }

        Source::firstOrCreate(['name' => 'Официальные тарифы Suno'], [
            'url' => 'https://suno.com/pricing',
        ]);
        Source::firstOrCreate(['name' => 'Официальные тарифы Claude'], [
            'url' => ClaudeSubscriptionPricing::PRICING_PAGE,
        ]);
        Source::firstOrCreate(['name' => 'Снимок счёта Claude Max 5×'], [
            'notes' => 'Сверка Claude Max за $100 в месяц. В историческом счёте 149,99 SGD с налогом, примерно $115,96.',
        ]);
    }
}
