<?php

declare(strict_types=1);

namespace App\Domains\Pricing;

use App\Models\ProductPlan;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PriceHistory
{
    public static function currentPlanPrices(): Builder
    {
        return DB::table('plan_prices as price')->whereNull('price.closed_at')
            ->where(static function (Builder $query): void {
                $query->where('price.channel', 'manual')
                    ->orWhereNotExists(DB::table('plan_prices as manual')
                        ->whereColumn('manual.term_id', 'price.term_id')
                        ->whereColumn('manual.market', 'price.market')
                        ->whereColumn('manual.currency', 'price.currency')
                        ->where('manual.channel', 'manual')->whereNull('manual.closed_at'));
            });
    }

    /**
     * @param  array<string,?int>  $prices
     * @param  array<string,int>|null  $regional
     */
    public function plan(ProductPlan $term, array $prices, ?array $regional, ?string $previous): bool
    {
        $key = ['term_id' => $term->id, 'market' => '*'];
        $changed = false;
        if ($previous !== null && $previous !== $term->channel) {
            $changed = $this->close(DB::table('plan_prices')->where($key)->where('channel', $previous));
        }
        if ($term->price_type !== 'fixed') {
            $regional = [];
        }
        if ($regional !== null) {
            $prices += $regional;
            $changed = $this->close(DB::table('plan_prices')->where($key)->where('channel', $term->channel)
                ->whereNotIn('currency', ['USD', ...array_keys($prices)])) || $changed;
        }

        foreach ($prices as $currency => $amount) {
            $changed = $this->record('plan_prices', $key + ['currency' => $currency, 'channel' => $term->channel], [
                'amount_minor' => $amount, 'source_id' => $term->source_id,
                'verified_on' => $term->verified_on?->toDateString(),
            ]) || $changed;
        }

        return $changed;
    }

    public function close(Builder $prices): bool
    {
        $prices->whereNull('closed_at');
        $latest = $prices->max($prices->from === 'plan_prices' ? 'checked_at' : 'observed_at');
        if ($latest !== null) {
            return $prices->update(['closed_at' => max(now()->toDateTimeString(), $latest)]) > 0;
        }

        return false;
    }

    /**
     * @param  array<string,int|string>  $key
     * @param  array<string,int|float|string|null>  $values
     */
    public function record(string $table, array $key, array $values): bool
    {
        PriceValues::validate($table, $key, $values);

        $current = DB::table($table)->where($key)->whereNull('closed_at')->first();
        $now = max(now()->toDateTimeString(), $current->checked_at ?? '', $current->observed_at ?? '');
        $check = $table === 'plan_prices' ? ['checked_at' => $now] : [];
        if ($table === 'plan_prices' && array_key_exists('verified_on', $values)) {
            $check['verified_on'] = $values['verified_on'];
            unset($values['verified_on']);
        }
        if ($current !== null) {
            if (array_replace((array) $current, $values) === (array) $current) {
                if ($check !== []) {
                    DB::table($table)->where('id', $current->id)->update($check);
                }

                return array_key_exists('verified_on', $check) && $check['verified_on'] !== $current->verified_on;
            }

            DB::table($table)->where('id', $current->id)->update(['closed_at' => $now]);
        }

        DB::table($table)->insert($key + $values + $check + ['observed_at' => $now]);

        return true;
    }
}
