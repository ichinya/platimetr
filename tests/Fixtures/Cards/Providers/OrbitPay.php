<?php

declare(strict_types=1);

namespace Tests\Fixtures\Cards\Providers;

use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
use App\Parsers\Contracts\Parser;
use Illuminate\Support\Facades\DB;

final class OrbitPay extends CardProvider
{
    public static function initialData(): array
    {
        return [
            'name' => 'Orbit Pay',
            'profile' => ['description' => 'Карта для проверки подключения провайдера'],
            'plans' => [[
                'id' => 'orbit-pay-basic',
                'plan' => 'Basic',
                'sourceUrl' => 'https://orbit.example/terms',
                'sourceDate' => '2026-12-01',
                'issueRub' => 1350,
                'monthlyUsd' => 0,
                'purchasePercent' => 0.75,
                'topupPercent' => 1,
                'transferPercent' => 0,
                'rate' => 91.25,
                'rateDate' => '2026-12-01',
            ]],
        ];
    }

    public static function sync(CardWriter $writer, ?Parser $parser): void
    {
        $json = DB::table('parser_runs')->where('parser_key', 'orbit-pay.terms')
            ->whereNotNull('source_url')->whereNotNull('snapshot')->latest('id')->value('snapshot');
        if (is_string($json)) {
            /** @var object{id:int,source_id:int} $plan */
            $plan = DB::table('card_plans')->where('slug', 'orbit-pay-basic')->sole();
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
