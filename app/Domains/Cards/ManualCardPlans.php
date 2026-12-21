<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Cards\Contracts\CardContract;
use App\Domains\Cards\Data\CardAmountsData;
use App\Domains\Cards\Providers\Kartli;
use App\Domains\Cards\Providers\Pipl;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** @phpstan-import-type Plan from CardContract */
final class ManualCardPlans
{
    public const array FIELDS = [
        'rate' => 'Курс, ₽ за 1 $',
        'issueRub' => 'Выпуск, ₽',
        'monthlyUsd' => 'Обслуживание, $ в месяц',
        'inactiveMonthlyUsd' => 'Месяц без покупок, $',
        'afterFirstYearMonthlyUsd' => 'После первого года, $ в месяц',
        'purchaseFeeUsd' => 'За покупку, $',
        'purchasePercent' => 'За покупку, %',
        'topupPercent' => 'Пополнение, %',
        'minBankFeeRub' => 'Мин. комиссия за пополнение, ₽',
        'minFundingRub' => 'Мин. пополнение, ₽',
        'transferPercent' => 'Перевод на карту, %',
        'minTransferUsd' => 'Мин. перевод, $',
        'conversionFeeUsd' => 'Конвертация, $',
        'conversionPercent' => 'Конвертация, %',
        'paymentLimitUsd' => 'Лимит за операцию, $',
        'dailyLimitUsd' => 'Лимит в сутки, $',
        'monthlyLimitUsd' => 'Лимит в месяц, $',
    ];

    private const array FEES = [
        'issue' => ['RUB', 'issueRub', null],
        'maintenance' => ['USD', 'monthlyUsd', null],
        'maintenance.inactive' => ['USD', 'inactiveMonthlyUsd', null],
        'maintenance.after_first_year' => ['USD', 'afterFirstYearMonthlyUsd', null],
        'purchase' => ['USD', 'purchaseFeeUsd', 'purchasePercent'],
        'topup' => ['RUB', null, 'topupPercent'],
        'transfer' => ['USD', null, 'transferPercent'],
        'conversion' => ['USD', 'conversionFeeUsd', 'conversionPercent'],
    ];

    private const array LIMITS = [
        'minFundingRub' => ['topup', 'operation', 'RUB'],
        'minTransferUsd' => ['transfer', 'operation', 'USD'],
        'paymentLimitUsd' => ['purchase', 'operation', 'USD'],
        'dailyLimitUsd' => ['purchase', 'day', 'USD'],
        'monthlyLimitUsd' => ['purchase', 'month', 'USD'],
    ];

    public function __construct(private readonly CardCatalog $catalog, private readonly CardWriter $writer) {}

    private function query(): Builder
    {
        return DB::table('card_plans as c')->join('card_providers as p', 'p.id', '=', 'c.provider_id')
            ->whereIn('p.slug', [Kartli::slug(), Pipl::slug()]);
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        $items = [];
        $providers = $this->query()->pluck('p.name', 'p.id');
        foreach ($this->catalog->plans($this->query()) as $providerId => $plans) {
            foreach ($plans as $plan) {
                $values = (new CardAmountsData($plan))->toArray();
                $conversion = $plan->fees['conversion'] ?? null;
                $values['conversionPercent'] = $conversion ? $conversion->fee_bps / 100 : null;
                $fields = self::FIELDS;
                if ($plan->options['freeActiveFirstYear'] ?? false) {
                    unset($fields['monthlyUsd']);
                }
                if (! isset($plan->fees['maintenance.after_first_year'])) {
                    unset($fields['afterFirstYearMonthlyUsd']);
                }
                $items[] = [
                    'provider' => $providers->get($providerId), 'plan' => $plan,
                    'fields' => $fields, 'values' => $values,
                ];
            }
        }

        return $items;
    }

    /** @param array<string,string|int|float|null> $values */
    public function update(int $id, array $values): void
    {
        DB::transaction(function () use ($id, $values): void {
            $query = $this->query()->where('c.id', $id);
            abort_if((clone $query)->lockForUpdate()->first(['c.id']) === null, 404);
            $plans = $this->catalog->plans($query);
            $plan = array_first($plans)[0] ?? abort(404);
            $date = now()->toDateTimeString();
            $changes = [
                'name' => $values['name'], 'is_published' => (bool) $values['is_published'],
                'checked_at' => $date, 'options->manualCheckedAt' => $date,
            ];
            DB::table('card_plans')->where('id', $id)->update($changes);
            $this->fees($plan, $values);
            $this->limits($plan, $values, $date);
            if (isset($values['rate'])) {
                $this->rate($plan, (int) round((float) $values['rate'] * 10_000), $date);
            }
        });
    }

    /**
     * @param  Plan  $plan
     * @param  array<string,string|int|float|null>  $values
     */
    private function fees(object $plan, array $values): void
    {
        foreach (self::FEES as $key => [$currency, $amount, $percent]) {
            $minimum = $key === 'topup' ? self::minor($values, 'minBankFeeRub') : null;
            $fixed = self::minor($values, $amount);
            $bps = self::minor($values, $percent);
            if ($fixed === null && $bps === null && $minimum === null) {
                continue;
            }

            $current = $plan->fees[$key] ?? null;
            [$operation, $condition] = array_pad(explode('.', $key), 2, 'standard');
            $this->writer->fee(
                $plan->id, $plan->source_id, $operation, $currency,
                $fixed ?? $current->fixed_minor ?? 0, $bps ?? $current->fee_bps ?? 0,
                $condition, $minimum ?? $current->minimum_fee_minor ?? null,
            );
        }
    }

    /** @param array<string,string|int|float|null> $values */
    private static function minor(array $values, ?string $key): ?int
    {
        return $key !== null && isset($values[$key]) ? (int) round((float) $values[$key] * 100) : null;
    }

    /**
     * @param  Plan  $plan
     * @param  array<string,string|int|float|null>  $values
     */
    private function limits(object $plan, array $values, string $date): void
    {
        foreach (self::LIMITS as $field => [$operation, $period, $currency]) {
            $value = self::minor($values, $field);
            if ($value !== null) {
                $this->writer->limit($plan->id, $plan->source_id, $date, $operation, $period, $currency,
                    $operation === 'purchase' ? null : $value, $operation === 'purchase' ? $value : null);
            }
        }
    }

    /** @param Plan $plan */
    private function rate(object $plan, int $rate, string $date): void
    {
        if ($plan->quote && $plan->quote->rub_ten_thousandths === $rate * $plan->quote->nominal) {
            return;
        }
        DB::table('exchange_rates')->updateOrInsert([
            'card_plan_id' => $plan->id, 'source_id' => $plan->source_id, 'kind' => 'card',
            'currency' => 'USD', 'effective_at' => $date,
        ], ['rub_ten_thousandths' => $rate, 'nominal' => 1, 'checked_at' => $date]);
    }
}
