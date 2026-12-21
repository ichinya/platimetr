<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Pricing\TaxRegions;
use App\Models\Source;
use App\Parsers\Contracts\Parser;
use App\Parsers\Rates\CbrRateSnapshot;
use App\Parsers\Rates\CbrUsdRate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class CardSynchronizer
{
    public function __construct(
        private readonly CardRegistry $registry,
        private readonly CardWriter $writer,
        private readonly CardDefaults $defaults,
        private readonly TaxRegions $taxRegions,
    ) {}

    public function sync(?Parser $parser = null): void
    {
        $providers = $this->registry->all();
        $refreshRates = $parser === null || $parser instanceof CbrUsdRate;
        if (! $refreshRates) {
            $providers = array_intersect_key($providers, [$parser->productSlug() => true]);
            if (! $providers) {
                return;
            }
        }

        DB::transaction(function () use ($parser, $providers, $refreshRates): void {
            if ($parser === null || DB::table('card_providers')->whereIn('slug', array_keys($providers))
                ->whereNotNull('profile')->count() < count($providers)) {
                $this->defaults->initialize($this->registry);
            }
            if ($refreshRates) {
                $this->rates();
            }
            foreach ($providers as $class) {
                /** @mago-expect analysis:possibly-static-access-on-interface ProviderDiscovery проверяет isInstantiable() перед регистрацией. */
                $class::sync($this->writer, $parser);
            }
            if ($parser === null) {
                $this->taxRegions->sync();
            }
        });
    }

    private function rates(): void
    {
        $rates = CbrRateSnapshot::latestRates();
        if (! $rates) {
            return;
        }

        $source = Source::firstOrCreate(['url' => CbrUsdRate::SOURCE], ['name' => 'Курсы валют · Банк России']);
        $checked = DB::table('parser_runs')->where('parser_key', CbrUsdRate::KEY)->whereNotNull('source_url')
            ->whereIn('status', ['baseline', 'changed', 'unchanged'])->latest('id')->value('checked_at');
        foreach ($rates as $currency => $quote) {
            $key = [
                'currency' => $currency, 'source_id' => $source->id,
                'effective_at' => (Carbon::createFromFormat('!d.m.Y', $quote['effective_on']) ?? throw new \UnexpectedValueException('Некорректная дата.'))->toDateString(),
            ];
            DB::table('exchange_rates')->updateOrInsert($key + ['kind' => 'official', 'card_plan_id' => null], [
                'nominal' => $quote['nominal'], 'rub_ten_thousandths' => $quote['rub_ten_thousandths'], 'checked_at' => $checked,
            ]);
        }
    }
}
