<?php

declare(strict_types=1);

namespace App\Domains\Pricing;

use App\Models\ProductPlan;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class PriceHistory
{
    public static function currentPlanPrices(): Builder
    {
        return DB::table('plan_prices as price')->whereNull('price.closed_at')
            ->where(function (Builder $query): void {
                $query->where('price.channel', 'manual')
                    ->orWhereNotExists(DB::table('plan_prices as manual')
                        ->whereColumn('manual.term_id', 'price.term_id')
                        ->whereColumn('manual.market', 'price.market')
                        ->whereColumn('manual.currency', 'price.currency')
                        ->where('manual.channel', 'manual')->whereNull('manual.closed_at'));
            });
    }

    public function plan(ProductPlan $term): void
    {
        $prices = ['USD' => $term->price_cents] + ($term->regional_prices ?? []);
        $key = ['term_id' => $term->id, 'market' => '*'];

        $obsolete = DB::table('plan_prices')->where($key)
            ->where(function (Builder $query) use ($prices, $term): void {
                $query->whereNotIn('currency', array_keys($prices))->orWhere('channel', '!=', $term->channel);
            });
        $this->close($obsolete);

        foreach ($prices as $currency => $amount) {
            $this->record('plan_prices', $key + ['currency' => $currency, 'channel' => $term->channel], [
                'amount_minor' => $amount, 'source_id' => $term->source_id,
            ]);
        }
    }

    public function close(Builder $prices): void
    {
        $prices->whereNull('closed_at');
        $latest = $prices->max($prices->from === 'plan_prices' ? 'checked_at' : 'observed_at');
        if ($latest !== null) {
            $prices->update(['closed_at' => max(now()->toDateTimeString(), $latest)]);
        }
    }

    /**
     * @param  array<string,int|string>  $key
     * @param  array<string,int|string|null>  $values
     */
    public function record(string $table, array $key, array $values): void
    {
        Currency::validate($key['currency']);
        if ($table === 'plan_prices' && trim($key['market']) === '') {
            throw new UnexpectedValueException('Укажите регион цены тарифа.');
        }
        if (isset($values['fixed_minor']) && (! is_int($values['fixed_minor']) || $values['fixed_minor'] < 0)) {
            throw new UnexpectedValueException('Фиксированная комиссия должна быть целым неотрицательным числом в минимальных единицах валюты.');
        }
        if ($table === 'merchant_offer_prices' && (! is_int($values['amount_minor']) || $values['amount_minor'] <= 0)) {
            throw new UnexpectedValueException('Цена предложения должна быть положительным целым числом копеек.');
        }
        if ($table === 'merchant_payment_methods' && ($key['method'] === 'base' || $values['fee_bps'] <= -10_000)) {
            throw new UnexpectedValueException('Проверьте способ оплаты и размер скидки посредника.');
        }

        $current = DB::table($table)->where($key)->whereNull('closed_at')->first();
        $now = max(now()->toDateTimeString(), $current->checked_at ?? '', $current->observed_at ?? '');
        $check = $table === 'plan_prices' ? ['checked_at' => $now] : [];
        if ($current !== null) {
            if (array_replace((array) $current, $values) === (array) $current) {
                if ($check !== []) {
                    DB::table($table)->where('id', $current->id)->update($check);
                }

                return;
            }

            DB::table($table)->where('id', $current->id)->update(['closed_at' => $now]);
        }

        DB::table($table)->insert($key + $values + $check + ['observed_at' => $now]);
    }
}
