<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class CardCatalog
{
    public function __construct(private readonly CardRegistry $registry) {}

    /** @return array<string, array<string, mixed>> */
    public function services(): array
    {
        return array_map(static fn (CardContract $provider): array => $provider->page(), $this->providers());
    }

    /** @return array{cardPlans:list<array<string,mixed>>, exchangeRates:array<string,array>, altynCard:?array, altynRate:?array, altynRules:?array} */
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

    /** @return array<string,CardContract> */
    private function providers(): array
    {
        $classes = $this->registry->all();
        $providers = DB::table('card_providers')->where('is_published', true)->whereNotNull('profile')
            ->whereIn('slug', array_keys($classes))->orderBy('id')->get();
        if ($providers->isEmpty()) {
            return [];
        }

        $latestQuote = DB::table('exchange_rates')->select('id')->whereColumn('card_plan_id', 'c.id')
            ->where('currency', 'USD')->orderByDesc('effective_at')->orderByDesc('id')->limit(1);
        $plans = DB::table('card_plans as c')->join('sources as s', 's.id', '=', 'c.source_id')
            ->whereIn('c.provider_id', $providers->pluck('id'))->where('c.is_published', true)
            ->select(['c.*', 's.url as source_url'])->selectSub($latestQuote, 'quote_id')->orderBy('c.id')->get();
        $ids = $plans->pluck('id');
        $fees = DB::table('card_fees')->whereIn('card_plan_id', $ids)->whereNull('closed_at')
            ->where('method', '*')->get()->groupBy('card_plan_id');
        $limits = DB::table('card_limits')->whereIn('card_plan_id', $ids)->where('method', '*')
            ->get()->groupBy('card_plan_id');
        $quotes = DB::table('exchange_rates')->whereIn('id', $plans->pluck('quote_id'))->get()->keyBy('id');

        $grouped = [];
        foreach ($plans as $plan) {
            $plan->fees = [];
            $plan->limits = [];
            foreach ($fees->get($plan->id, []) as $fee) {
                $name = $fee->condition_code === 'standard' ? $fee->operation : $fee->operation.'.'.$fee->condition_code;
                $plan->fees[$name] = $fee;
            }
            foreach ($limits->get($plan->id, []) as $limit) {
                $plan->limits[$limit->operation.'.'.$limit->period] = $limit;
            }
            $plan->quote = $quotes->get($plan->quote_id);
            $plan->options = json_decode($plan->options ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $grouped[$plan->provider_id][] = $plan;
        }

        $result = [];
        foreach ($providers as $provider) {
            if (isset($grouped[$provider->id])) {
                $class = $classes[$provider->slug];
                $result[$provider->slug] = new $class($provider, $grouped[$provider->id]);
            }
        }

        return $result;
    }

    /** @return array<string,array{effective_on:string,nominal:int,rub_ten_thousandths:int}> */
    private function officialRates(): array
    {
        $quotes = DB::table('exchange_rates')->where('kind', 'official');
        $date = (clone $quotes)->where('currency', 'USD')->max('effective_at');
        if (! $date) {
            return [];
        }

        $rates = [];
        foreach ($quotes->where('effective_at', $date)->get() as $row) {
            $rates[$row->currency] = [
                'effective_on' => Carbon::parse($date)->format('d.m.Y'),
                'nominal' => $row->nominal, 'rub_ten_thousandths' => $row->rub_ten_thousandths,
            ];
        }

        return $rates;
    }
}
