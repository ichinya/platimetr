<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Support\ManualPricing;

final class KlingPricing extends ManualPricing
{
    public const string SOURCE = 'https://kling.ai/app/membership/membership-plan';

    public const string VERIFIED_ON = '2026-12-20';

    protected const string SERVICE = 'Kling';

    protected const array PLANS = [
        'standard' => [
            'name' => 'Standard', 'period' => 'месяц', 'price_cents' => 880,
            'note' => 'Показана стоимость продления. Первый месяц по акции — $6,99. Цена без скидок — $10.',
        ],
        'standard-1y' => ['name' => 'Standard (год)', 'period' => 'год', 'price_cents' => 7920],
        'pro' => [
            'name' => 'Pro', 'period' => 'месяц', 'price_cents' => 3256,
            'note' => 'Показана стоимость продления. Первый месяц по акции — $25,99. Цена без скидок — $37.',
        ],
        'pro-1y' => ['name' => 'Pro (год)', 'period' => 'год', 'price_cents' => 29_304],
        'premier' => [
            'name' => 'Premier', 'period' => 'месяц', 'price_cents' => 18_199,
            'note' => 'Показана стоимость продления. Первый месяц по акции — $144,99. Цена без скидок — $207.',
        ],
        'premier-1y' => ['name' => 'Premier (год)', 'period' => 'год', 'price_cents' => 163_999],
        'ultra-plus' => [
            'name' => 'Ultra+', 'period' => 'месяц', 'price_cents' => 54_499,
            'note' => 'Показана стоимость продления. Первый месяц по акции — $432,99. Цена без скидок — $619.',
        ],
        'ultra-plus-1y' => ['name' => 'Ultra+ (год)', 'period' => 'год', 'price_cents' => 490_299],
    ];
}
