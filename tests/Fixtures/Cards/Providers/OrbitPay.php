<?php

declare(strict_types=1);

namespace Tests\Fixtures\Cards\Providers;

use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
use App\Domains\Cards\Data\CardData;
use App\Domains\Cards\Data\CardFeesData;
use App\Domains\Cards\Data\CardFundingData;
use App\Domains\Cards\Data\CardOptionsData;
use App\Domains\Cards\Data\CardSourceData;
use App\Domains\Cards\Data\CardUpdateData;

class OrbitPay extends CardProvider
{
    public static function service(): array
    {
        return [
            'name' => 'Orbit Pay',
            'url' => 'https://orbit.example/terms',
            'profile' => ['description' => 'Карта для проверки подключения провайдера'],
        ];
    }

    public static function sync(CardWriter $writer, array $service, CardUpdateData $update): void
    {
        $plan = $writer->ensurePlan($service, new CardData(
            slug: 'orbit-pay-basic',
            name: 'Basic',
            fees: new CardFeesData(
                issueRub: 1350,
                purchasePercent: 0.75,
                monthlyUsd: 0,
            ),
            funding: new CardFundingData(
                topupPercent: 1,
                transferPercent: 0,
                rate: 91.25,
                rateDate: '2026-12-01',
            ),
            options: new CardOptionsData(
                source: new CardSourceData(sourceDate: '2026-12-01'),

            ),
        ));
        if ($update->tariffs !== null) {
            /** @var array{issue:array{kopecks:int}} $terms */
            $terms = $update->tariffs['terms'];
            $writer->fee($plan->id, $plan->source_id, 'issue', 'RUB', $terms['issue']['kopecks']);
        }
    }

    protected function paymentDetails(object $plan): array
    {
        return ['Пополнение' => 'Перевод по СБП'];
    }
}
