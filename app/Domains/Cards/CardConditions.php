<?php

declare(strict_types=1);

namespace App\Domains\Cards;

/** @phpstan-import-type InitialPlan from CardDefaults */
final class CardConditions
{
    public function __construct(private readonly CardWriter $writer) {}

    /** @param InitialPlan $plan */
    public function save(int $id, int $sourceId, string $checked, array $plan): void
    {
        $minor = static fn (int|float $value): int => (int) round($value * 100);
        $this->writer->issue($id, $sourceId, $plan['issueRub'] ?? null, $plan['issueUsd'] ?? null);

        if (isset($plan['purchaseFeeUsd']) || isset($plan['purchasePercent'])) {
            $this->writer->fee($id, $sourceId, 'purchase', 'USD', $minor($plan['purchaseFeeUsd'] ?? 0), $minor($plan['purchasePercent'] ?? 0));
        }
        if (isset($plan['topupPercent'])) {
            $this->writer->fee($id, $sourceId, 'topup', 'RUB', 0, $minor($plan['topupPercent']), minimum: isset($plan['minBankFeeRub']) ? $minor($plan['minBankFeeRub']) : null);
        }
        if (isset($plan['transferPercent'])) {
            $this->writer->fee($id, $sourceId, 'transfer', 'USD', 0, $minor($plan['transferPercent']));
        }
        foreach (['monthlyUsd' => 'standard', 'inactiveMonthlyUsd' => 'inactive', 'afterFirstYearMonthlyUsd' => 'after_first_year'] as $field => $condition) {
            if (isset($plan[$field])) {
                $this->writer->fee($id, $sourceId, 'maintenance', 'USD', $minor($plan[$field]), condition: $condition);
            }
        }
        if (isset($plan['conversionBps'])) {
            $this->writer->fee($id, $sourceId, 'conversion', 'USD', $minor($plan['conversionFeeUsd']), $plan['conversionBps']);
        }
        $this->limits($id, $sourceId, $checked, $plan);
    }

    /** @param InitialPlan $plan */
    private function limits(int $id, int $sourceId, string $checked, array $plan): void
    {
        $minor = static fn (int|float $value): int => (int) round($value * 100);
        if (isset($plan['minFundingRub'])) {
            $this->writer->limit($id, $sourceId, $checked, 'topup', 'operation', 'RUB', $minor($plan['minFundingRub']), null);
        }
        if (isset($plan['minTransferUsd'])) {
            $this->writer->limit($id, $sourceId, $checked, 'transfer', 'operation', 'USD', $minor($plan['minTransferUsd']), null);
        }
        if (isset($plan['monthlyLimitUsd'])) {
            $this->writer->limit($id, $sourceId, $checked, 'purchase', 'month', 'USD', null, $minor($plan['monthlyLimitUsd']));
        }
    }
}
