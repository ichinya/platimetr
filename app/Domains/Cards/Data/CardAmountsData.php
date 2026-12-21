<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

use App\Domains\Cards\Contracts\CardContract;

/** @phpstan-import-type Plan from CardContract */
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
        $purchase = $fees['purchase'] ?? null;
        $maintenance = $fees['maintenance'] ?? null;
        $conversion = $fees['conversion'] ?? null;

        return new CardFeesData(
            issueRub: self::issueFee($issue, 'RUB'),
            issueUsd: self::issueFee($issue, 'USD'),
            purchaseFeeUsd: $purchase?->fixedAmount(),
            purchasePercent: $purchase?->percent(),
            monthlyUsd: $maintenance?->currency === 'USD' ? $maintenance->fixedAmount() : null,
            inactiveMonthlyUsd: ($fees['maintenance.inactive'] ?? null)?->fixedAmount(),
            afterFirstYearMonthlyUsd: ($fees['maintenance.after_first_year'] ?? null)?->fixedAmount(),
            conversionBps: $conversion?->feeBps,
            conversionFeeUsd: $conversion?->fixedAmount(),
            monthlyLimitUsd: self::minor($plan->limits['purchase.month']->maximum_minor ?? null),
        );
    }

    /** @param Plan $plan */
    private static function funding(object $plan): CardFundingData
    {
        $topup = $plan->fees['topup'] ?? null;

        return new CardFundingData(
            topupPercent: $topup?->percent(),
            minBankFeeRub: $topup?->minimumAmount(),
            transferPercent: ($plan->fees['transfer'] ?? null)?->percent(),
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

    private static function issueFee(?CardFeeData $fee, string $currency): ?float
    {
        if ($fee === null) {
            return null;
        }

        return $fee->currency === $currency ? $fee->fixedAmount() : 0;
    }
}
