<?php

declare(strict_types=1);

namespace Tests\Fixtures\Cards\Providers;

use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
use App\Domains\Cards\Data\CardData;
use App\Domains\Cards\Data\CardFeesData;
use App\Domains\Cards\Data\CardFundingData;
use App\Parsers\Contracts\Parser;
use Illuminate\Support\Facades\DB;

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

    public static function sync(CardWriter $writer, array $service, ?Parser $parser): void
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
            options: [
                'sourceDate' => '2026-12-01',
            ],
        ));
        $json = DB::table('parser_runs')->where('parser_key', 'orbit-pay.terms')
            ->whereNotNull('source_url')->whereNotNull('snapshot')->latest('id')->value('snapshot');
        if (is_string($json)) {
            /** @var array{issue:array{kopecks:int}} $terms */
            $terms = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            $writer->fee($plan->id, $plan->source_id, 'issue', 'RUB', $terms['issue']['kopecks']);
        }
    }

    protected function paymentDetails(object $plan): array
    {
        return ['Пополнение' => 'Перевод по СБП'];
    }
}
