<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

use App\Domains\Cards\Contracts\CardContract;

/**
 * @phpstan-import-type Plan from CardContract
 * @phpstan-import-type CardFee from CardContract
 */
final readonly class CardAmountsData
{
    public CardFeesData $fees;

    public CardFundingData $funding;

    public ?float $paymentLimitUsd;

    public ?float $dailyLimitUsd;

    /** @var list<string> */
    public array $unlimitedPeriods;

    /** @param Plan $plan */
    public function __construct(object $plan)
    {
        $this->fees = self::fees($plan);
        $this->funding = self::funding($plan);
        $this->paymentLimitUsd = self::minor($plan->limits['purchase.operation']->maximum_minor ?? null);
        $this->dailyLimitUsd = self::minor($plan->limits['purchase.day']->maximum_minor ?? null);
        $unlimited = [];
        foreach (['operation', 'day', 'month'] as $period) {
            if (! ($plan->limits['purchase.'.$period]->unlimited ?? false)) {
                continue;
            }

            $unlimited[] = $period;
        }
        $this->unlimitedPeriods = $unlimited;
    }

    /** @param Plan $plan */
    private static function fees(object $plan): CardFeesData
    {
        $fees = $plan->fees;
        $issue = $fees['issue'] ?? null;

        return new CardFeesData(
            issueRub: self::issueFee($issue, 'RUB'),
            issueUsd: self::issueFee($issue, 'USD'),
            purchaseFeeUsd: self::minor($fees['purchase']->fixed_minor ?? null),
            purchasePercent: self::minor($fees['purchase']->fee_bps ?? null),
            monthlyUsd: ($fees['maintenance']->currency ?? null) === 'USD' ? $fees['maintenance']->fixed_minor / 100 : null,
            inactiveMonthlyUsd: self::minor($fees['maintenance.inactive']->fixed_minor ?? null),
            afterFirstYearMonthlyUsd: self::minor($fees['maintenance.after_first_year']->fixed_minor ?? null),
            conversionBps: $fees['conversion']->fee_bps ?? null,
            conversionFeeUsd: self::minor($fees['conversion']->fixed_minor ?? null),
            monthlyLimitUsd: self::minor($plan->limits['purchase.month']->maximum_minor ?? null),
        );
    }

    /** @param Plan $plan */
    private static function funding(object $plan): CardFundingData
    {
        return new CardFundingData(
            topupPercent: self::minor($plan->fees['topup']->fee_bps ?? null),
            minBankFeeRub: self::minor($plan->fees['topup']->minimum_fee_minor ?? null),
            transferPercent: self::minor($plan->fees['transfer']->fee_bps ?? null),
            minFundingRub: self::minor($plan->limits['topup.operation']->minimum_minor ?? null),
            minTransferUsd: self::minor($plan->limits['transfer.operation']->minimum_minor ?? null),
            rate: $plan->quote ? $plan->quote->rub_ten_thousandths / (10_000 * $plan->quote->nominal) : null,
            rateDate: $plan->quote->effective_at ?? null,
        );
    }

    /** @return array<string,float|int|string|list<string>|null> */
    public function toArray(): array
    {
        return get_object_vars($this->fees) + get_object_vars($this->funding) + [
            'paymentLimitUsd' => $this->paymentLimitUsd,
            'dailyLimitUsd' => $this->dailyLimitUsd,
            'unlimitedPeriods' => $this->unlimitedPeriods,
        ];
    }

    private static function minor(?int $minor): ?float
    {
        return $minor === null ? null : $minor / 100;
    }

    /**
     * @param object|null $fee
     * @param string $currency
     * @return float|null
     */
    private static function issueFee(?object $fee, string $currency): ?float
    {
        if ($fee === null) {
            return null;
        }

        return $fee->currency === $currency ? $fee->fixed_minor / 100 : 0;
    }
}
