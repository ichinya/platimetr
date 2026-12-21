<?php

declare(strict_types=1);

namespace App\Domains\Cards;

/**
 * @phpstan-import-type CardFee from CardContract
 * @phpstan-import-type Plan from CardContract
 */
final class CardAmounts
{
    /**
     * @param  Plan  $plan
     * @return array<string,int|float|null>
     */
    public static function forPlan(object $plan): array
    {
        $fees = $plan->fees;
        $limits = $plan->limits;
        $issue = $fees['issue'] ?? null;
        $purchase = $fees['purchase'] ?? null;
        $maintenance = $fees['maintenance'] ?? null;
        $data = [
            'issueRub' => CardCharges::issueFee($issue, 'RUB'),
            'issueUsd' => CardCharges::issueFee($issue, 'USD'),
            'purchaseFeeUsd' => self::minor($purchase?->fixed_minor),
            'purchasePercent' => self::minor($purchase?->fee_bps),
            'monthlyUsd' => $maintenance?->currency === 'USD' ? $maintenance->fixed_minor / 100 : null,
            'topupPercent' => self::minor($fees['topup']->fee_bps ?? null),
            'transferPercent' => self::minor($fees['transfer']->fee_bps ?? null),
            'minBankFeeRub' => ($fees['topup']->minimum_fee_minor ?? 0) / 100,
            'minTransferUsd' => self::minor($limits['transfer.operation']->minimum_minor ?? null),
            'minFundingRub' => self::minor($limits['topup.operation']->minimum_minor ?? null),
            'monthlyLimitUsd' => self::minor($limits['purchase.month']->maximum_minor ?? null),
            'conversionFeeUsd' => ($fees['conversion']->fixed_minor ?? 0) / 100,
            'conversionBps' => $fees['conversion']->fee_bps ?? 0,
        ];
        foreach (['inactive' => 'inactiveMonthlyUsd', 'after_first_year' => 'afterFirstYearMonthlyUsd'] as $condition => $field) {
            if (isset($fees['maintenance.'.$condition])) {
                $data[$field] = $fees['maintenance.'.$condition]->fixed_minor / 100;
            }
        }

        return $data;
    }

    private static function minor(?int $minor): ?float
    {
        return $minor === null ? null : $minor / 100;
    }
}
