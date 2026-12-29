<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Cards\Contracts\CardContract;
use App\Domains\Cards\Data\CardFeeData;
use App\Domains\Cards\Data\CardOptionsData;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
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

    /** @return array<string, array{slug:string,name:string,plans:list<array{id:string,name:string,...}>,...}> */
    public function services(?bool $verificationRequired = null): array
    {
        $services = [];
        foreach ($this->providers() as $slug => $provider) {
            /** @var array{slug:string,name:string,plans:list<array{id:string,name:string,...}>,...}|null $page */
            $page = $provider->page($verificationRequired);
            if ($page !== null) {
                $services[$slug] = $page;
            }
        }

        return $services;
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

    public function planSettings(): Builder
    {
        return DB::table('card_plans as c')
            ->join('card_providers as p', 'p.id', '=', 'c.provider_id')
            ->whereIn('p.slug', array_keys($this->registry->all()))
            ->leftJoin('exchange_rates as r', function (JoinClause $join): void {
                $join->where('r.id', '=', $this->latestQuoteId())->where('r.kind', 'card');
            })
            ->select([
                'c.id', 'c.name', 'c.is_published', 'c.checked_at', 'c.source_id', 'p.name as provider',
                'r.rub_ten_thousandths as manual_rate', 'r.nominal',
            ]);
    }

    private function latestQuoteId(): Builder
    {
        return DB::table('exchange_rates')->select('id')->whereColumn('card_plan_id', 'c.id')
            ->where('currency', 'USD')->orderByDesc('effective_at')->orderByDesc('id')->limit(1);
    }

    /** @return array<int,non-empty-list<Plan>> */
    private function plans(Builder $query): array
    {
        /** @var Collection<int,object{id:int,provider_id:int,options:?string,quote_id:?int,verification_required:?int}> $plans */
        $plans = $query->join('sources as s', 's.id', '=', 'c.source_id')
            ->select(['c.*', 's.url as source_url'])->selectSub($this->latestQuoteId(), 'quote_id')->orderBy('c.id')->get();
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
                'verification_required' => $row->verification_required === null ? null : (bool) $row->verification_required,
                'fees' => $planFees,
                'limits' => $planLimits,
                'quote' => $row->quote_id === null ? null : $quotes->get($row->quote_id),
                'options' => CardOptionsData::fromJson($row->options),
            ];
            $grouped[$plan->provider_id][] = $plan;
        }

        return $grouped;
    }

    /** @return array<string,array{effective_on:string,nominal:int,rub_ten_thousandths:int}> */
    private function officialRates(): array
    {
        $latest = DB::table('exchange_rates')->where('kind', 'official')->where('currency', 'USD')
            ->select('effective_at')->latest('effective_at')->limit(1);
        /** @var Collection<int,object{currency:string,nominal:int,rub_ten_thousandths:int,effective_at:string}> $rows */
        $rows = DB::table('exchange_rates')->where('kind', 'official')->where('effective_at', '=', $latest)->get();

        $rates = [];
        foreach ($rows as $row) {
            $rates[$row->currency] = [
                'effective_on' => Carbon::parse($row->effective_at)->format('d.m.Y'),
                'nominal' => $row->nominal,
                'rub_ten_thousandths' => $row->rub_ten_thousandths,
            ];
        }

        return $rates;
    }
}
