<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Cards\Data\CardUpdateData;
use App\Domains\Pricing\TaxRegions;
use App\Models\Source;
use App\Parsers\Cards\AltynRules;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\MerchantParser;
use App\Parsers\Contracts\Parser;
use App\Parsers\ParserRegistry;
use App\Parsers\Rates\CbrRateSnapshot;
use App\Parsers\Rates\CbrUsdRate;
use App\Parsers\Support\ParserHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class CardSynchronizer
{
    public function __construct(
        private readonly CardRegistry $registry,
        private readonly CardWriter $writer,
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

        $sources = $parser === null ? app(ParserRegistry::class)->byService() : [$parser->productSlug() => [$parser]];
        DB::transaction(function () use ($parser, $providers, $refreshRates, $sources): void {
            if ($refreshRates) {
                $this->syncOfficialRates();
            }
            foreach ($providers as $slug => $class) {
                $markup = $class::USD_MARKUP_BPS;
                if ($parser instanceof CbrUsdRate && $markup === null) {
                    continue;
                }

                /** @mago-expect analysis:possibly-static-access-on-interface ProviderDiscovery проверяет isInstantiable() перед регистрацией. */
                $service = $this->writer->register($slug, $class::service());
                $update = $this->updateFor($sources[$slug] ?? []);
                /** @mago-expect analysis:possibly-static-access-on-interface ProviderDiscovery проверяет isInstantiable() перед регистрацией. */
                $class::sync($this->writer, $service, $update);
                if ($markup !== null) {
                    $this->writer->estimateFromOfficialRate($service['id'], $markup);
                }
            }
            if ($parser === null && ! DB::table('tax_regions')->exists()) {
                $this->taxRegions->sync();
            }
        });
    }

    /**
     * @param  array<array-key,Parser>  $sources
     */
    private function updateFor(array $sources): CardUpdateData
    {
        $tariffs = null;
        $rules = null;
        foreach ($sources as $source) {
            if ($source instanceof CatalogParser || $source instanceof MerchantParser) {
                continue;
            }
            if ($source instanceof AltynRules) {
                $rules = ParserHistory::latestSnapshot($source);

                continue;
            }
            $tariffs = ParserHistory::latestSnapshot($source) ?? $tariffs;
        }

        return new CardUpdateData($tariffs, $rules);
    }

    private function syncOfficialRates(): void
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
