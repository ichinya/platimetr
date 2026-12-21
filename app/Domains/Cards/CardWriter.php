<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Pricing\Currency;
use App\Domains\Pricing\PriceHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/** @phpstan-import-type InitialPlan from CardDefaults */
final class CardWriter
{
    public function __construct(private readonly PriceHistory $history) {}

    /** @param InitialPlan $plan */
    public function seedRate(int $id, int $sourceId, array $plan, string $checked): void
    {
        if (isset($plan['rateDate'], $plan['rate']) && ! DB::table('exchange_rates')->where('card_plan_id', $id)->where('currency', 'USD')->exists()) {
            $rate = (int) round($plan['rate'] * 10_000);
            if ($rate <= 0) {
                throw new UnexpectedValueException("Курс для карты {$plan['id']} должен быть положительным.");
            }
            DB::table('exchange_rates')->insert([
                'card_plan_id' => $id, 'source_id' => $sourceId, 'currency' => 'USD', 'kind' => 'card',
                'nominal' => 1, 'rub_ten_thousandths' => $rate,
                'effective_at' => $plan['rateDate'], 'checked_at' => $checked,
            ]);
        }
    }

    public function usdEstimate(int $planId, string $effectiveOn, int $kopecks): void
    {
        if ($kopecks <= 0) {
            throw new UnexpectedValueException('Расчётный курс доллара должен быть положительным.');
        }

        $date = (Carbon::createFromFormat('!d.m.Y', $effectiveOn) ?? throw new UnexpectedValueException('Некорректная дата.'))->toDateString();
        $official = DB::table('exchange_rates')->where(['currency' => 'USD', 'kind' => 'official', 'effective_at' => $date])
            ->latest('id')->first();
        if (! $official) {
            return;
        }

        DB::table('exchange_rates')->updateOrInsert([
            'currency' => 'USD', 'source_id' => $official->source_id, 'effective_at' => $date,
            'kind' => 'estimate', 'card_plan_id' => $planId,
        ], [
            'nominal' => 1, 'rub_ten_thousandths' => $kopecks * 100, 'checked_at' => $official->checked_at,
        ]);
    }

    public function fee(int $planId, int $sourceId, string $operation, string $currency, int $fixed = 0, int $bps = 0, string $condition = 'standard', ?int $minimum = null): void
    {
        $this->history->record('card_fees', [
            'card_plan_id' => $planId, 'operation' => $operation, 'currency' => $currency,
            'method' => '*', 'condition_code' => $condition,
        ], ['source_id' => $sourceId, 'fixed_minor' => $fixed, 'fee_bps' => $bps, 'minimum_fee_minor' => $minimum]);
    }

    public function limit(int $planId, int $sourceId, string $checked, string $operation, string $period, string $currency, ?int $min, ?int $max): void
    {
        Currency::validate($currency);
        if ($min !== null && $max !== null && $min > $max) {
            throw new UnexpectedValueException('Минимальная сумма операции превышает максимальную.');
        }

        DB::table('card_limits')->updateOrInsert([
            'card_plan_id' => $planId, 'operation' => $operation, 'period' => $period, 'currency' => $currency, 'method' => '*',
        ], [
            'minimum_minor' => $min, 'maximum_minor' => $max, 'unlimited' => $max === null && $min === null,
            'source_id' => $sourceId, 'checked_at' => $checked,
        ]);
    }

    public function issue(int $planId, int $sourceId, int|float|null $rubles, int|float|null $dollars): void
    {
        if ($dollars !== null && ($rubles ?? 0) <= 0) {
            $this->fee($planId, $sourceId, 'issue', 'USD', (int) round($dollars * 100));
        } elseif ($rubles !== null) {
            $this->fee($planId, $sourceId, 'issue', 'RUB', (int) round($rubles * 100));
        }
    }
}
