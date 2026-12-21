<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Cards\Contracts\CardContract;
use App\Domains\Cards\Data\CardFeeData;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Provider from CardContract
 * @phpstan-import-type Plan from CardContract
 * @phpstan-import-type CardLimit from CardContract
 */
final class CardCatalog
{
    public function __construct(private readonly CardRegistry $registry) {}

    /** @return array<string, array<string, mixed>> */
    public function services(): array
    {
        return array_map(static fn (CardContract $provider): array => $provider->page(), $this->providers());
    }

    /** @return array{cardPlans:list<array<string,mixed>>, exchangeRates:array<string,array>, altynCard:?array, altynRate:?array, altynRules:?array,...} */
    public function calculatorData(): array
    {
        $rates = $this->officialRates();
        $data = ['cardPlans' => [], 'exchangeRates' => $rates];
        foreach ($this->providers() as $provider) {
            $values = $provider->calculatorData($rates);
            array_push($data['cardPlans'], ...$values['cardPlans']);
            $data += $values;
        }

        return $data + ['altynCard' => null, 'altynRate' => null, 'altynRules' => null];
    }

    /** @return array<string,CardContract>
     * @throws \ReflectionException|\JsonException
     */
    private function providers(): array
    {
        $classes = $this->registry->all();
        /** @var Collection<int,Provider> $providers */
        $providers = DB::table('card_providers')->where('is_published', true)->whereNotNull('profile')
            ->whereIn('slug', array_keys($classes))->orderBy('id')->get();
        if ($providers->isEmpty()) {
            return [];
        }

        $query = DB::table('card_plans as c')->whereIn('c.provider_id', $providers->pluck('id'))->where('c.is_published', true);
        $grouped = $this->plans($query);

        $result = [];
        foreach ($providers as $provider) {
            if (! isset($grouped[$provider->id])) {
                continue;
            }

            $class = $classes[$provider->slug];
            $result[$provider->slug] = new \ReflectionClass($class)->newInstance($provider, $grouped[$provider->id]);
        }

        return $result;
    }

    /** @return array<int,non-empty-list<Plan>> */
    public function plans(Builder $query): array
    {
        $latestQuote = DB::table('exchange_rates')->select('id')->whereColumn('card_plan_id', 'c.id')
            ->where('currency', 'USD')->orderByDesc('effective_at')->orderByDesc('id')->limit(1);
        /** @var Collection<int,object{id:int,provider_id:int,options:?string,quote_id:?int}> $plans */
        $plans = $query->join('sources as s', 's.id', '=', 'c.source_id')
            ->select(['c.*', 's.url as source_url'])->selectSub($latestQuote, 'quote_id')->orderBy('c.id')->get();
        $ids = $plans->pluck('id');
        $fees = DB::table('card_fees')->whereIn('card_plan_id', $ids)->whereNull('closed_at')
            ->where('method', '*')->get()->groupBy('card_plan_id');
        $limits = DB::table('card_limits')->whereIn('card_plan_id', $ids)->where('method', '*')
            ->get()->groupBy('card_plan_id');
        $quotes = DB::table('exchange_rates')->whereIn('id', $plans->pluck('quote_id'))->get()->keyBy('id');

        /** @var array<int,non-empty-list<Plan>> $grouped */
        $grouped = [];
        foreach ($plans as $row) {
            $planFees = [];
            $planLimits = [];
            /** @var object{operation:string,condition_code:string,currency:string,fixed_minor:int,fee_bps:int,minimum_fee_minor:?int} $feeRow */
            foreach ($fees->get($row->id, []) as $feeRow) {
                $name = $feeRow->condition_code === 'standard' ? $feeRow->operation : $feeRow->operation.'.'.$feeRow->condition_code;
                $planFees[$name] = new CardFeeData(
                    currency: $feeRow->currency,
                    fixedMinor: $feeRow->fixed_minor,
                    feeBps: $feeRow->fee_bps,
                    minimumFeeMinor: $feeRow->minimum_fee_minor,
                );
            }
            /** @var CardLimit $limit */
            foreach ($limits->get($row->id, []) as $limit) {
                $planLimits[$limit->operation.'.'.$limit->period] = $limit;
            }
            /** @var Plan $plan */
            $plan = (object) [
                ...(array) $row,
                'fees' => $planFees,
                'limits' => $planLimits,
                'quote' => $row->quote_id === null ? null : $quotes->get($row->quote_id),
                'options' => json_decode($row->options ?? '{}', true, flags: JSON_THROW_ON_ERROR),
            ];
            $grouped[$plan->provider_id][] = $plan;
        }

        return $grouped;
    }

    /** @return array<string,array{effective_on:string,nominal:int,rub_ten_thousandths:int}> */
    private function officialRates(): array
    {
        $quotes = DB::table('exchange_rates')->where('kind', 'official');
        $date = (clone $quotes)->where('currency', 'USD')->max('effective_at');
        if (! is_string($date)) {
            return [];
        }

        $effectiveOn = Carbon::parse($date)->format('d.m.Y');
        /** @var Collection<int,object{currency:string,nominal:int,rub_ten_thousandths:int}> $rows */
        $rows = $quotes->where('effective_at', $date)->get();

        $rates = [];
        foreach ($rows as $row) {
            $rates[$row->currency] = [
                'effective_on' => $effectiveOn,
                'nominal' => $row->nominal,
                'rub_ten_thousandths' => $row->rub_ten_thousandths,
            ];
        }

        return $rates;
    }

    /**
     * @param  non-empty-array<string,?string>  $sources  Source URLs and their matching reference URLs.
     * @return array{checked_on:string,terms:array<string,array<string,mixed>>}|null
     */
    public static function latestSnapshot(string $key, array $sources): ?array
    {
        $runs = DB::table('parser_runs')->where('parser_key', $key)
            ->where(static function (Builder $query) use ($sources): void {
                foreach ($sources as $source => $reference) {
                    $query->orWhere(static function (Builder $pair) use ($source, $reference): void {
                        $pair->where('source_url', $source)->where('reference_url', $reference);
                    });
                }
            })
            ->whereIn('status', ['baseline', 'changed', 'unchanged'])->latest('id');
        /** @var object{id:int,checked_at:string,snapshot:?string}|null $run */
        $run = (clone $runs)->first(['id', 'checked_at', 'snapshot']);
        if ($run === null) {
            return null;
        }
        $snapshot = $run->snapshot ?? $runs->where('id', '<', $run->id)->whereNotNull('snapshot')->value('snapshot');

        if (! is_string($snapshot)) {
            return null;
        }
        /** @var array<string,array<string,mixed>> $terms */
        $terms = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);

        return [
            'checked_on' => Carbon::parse($run->checked_at, 'UTC')->timezone('Asia/Yekaterinburg')->format('d.m.Y'),
            'terms' => $terms,
        ];
    }
}
