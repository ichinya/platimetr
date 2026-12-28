<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * @phpstan-type Methods array<string,array{fee_bps:int,fee_basis:string,fixed_minor?:int,is_estimate?:int}>
 *
 * @phpstan-import-type Quote from MerchantContract
 */
final class MerchantPricing
{
    /** @param list<int> $merchantIds
     * @return array<int,Methods>
     */
    public static function current(array $merchantIds): array
    {
        $methods = [];
        /** @var object{merchant_id:int,method:string,fee_bps:int,fee_basis:string,fixed_minor:int,is_estimate:int} $row */
        foreach (DB::table('merchant_payment_methods')->whereIn('merchant_id', $merchantIds)
            ->where('currency', 'RUB')->whereNull('closed_at')->get() as $row) {
            $methods[$row->merchant_id][$row->method] = [
                'fee_bps' => $row->fee_bps, 'fee_basis' => $row->fee_basis,
                'fixed_minor' => $row->fixed_minor, 'is_estimate' => $row->is_estimate,
            ];
        }

        return $methods;
    }

    /**
     * @param  Methods  $methods
     * @return array<string,int|float>
     */
    public static function estimates(array $methods): array
    {
        $fees = [];
        foreach ($methods as $method => $rule) {
            if (! ($rule['is_estimate'] ?? true)) {
                continue;
            }
            $bps = $rule['fee_bps'];
            $fees[$method] = abs($bps) * 100 / self::denominator($rule['fee_basis'], $bps);
        }

        return $fees;
    }

    private static function denominator(string $basis, int $bps): int
    {
        if ($basis === 'total' && ($bps < 0 || $bps >= 10_000)) {
            throw new UnexpectedValueException('Некорректная доля комиссии в итоговой сумме.');
        }

        return $basis === 'total' ? 10_000 - $bps : 10_000;
    }

    /**
     * @param  Methods  $methods
     * @param  array<string,int>  $observed
     * @return Quote|null
     */
    public static function quote(?int $base, array $methods, array $observed): ?array
    {
        $totals = $observed;
        unset($totals['base']);
        if ($base !== null) {
            foreach ($methods as $method => $rule) {
                if (isset($totals[$method])) {
                    continue;
                }
                $bps = $rule['fee_bps'];
                $denominator = self::denominator($rule['fee_basis'], $bps);
                $round = $rule['fee_basis'] === 'total' ? $denominator - 1 : 5000;
                $fee = intdiv($base * abs($bps) + $round, $denominator);
                $totals[$method] = $base + ($bps < 0 ? -$fee : $fee) + ($rule['fixed_minor'] ?? 0);
            }
            foreach (['card', 'sbp'] as $method) {
                if (! isset($totals[$method])) {
                    continue;
                }
                $totals[$method.'Fee'] = $totals[$method] - $base;
            }
        }

        if (! isset($totals['sbp'])) {
            return null;
        }

        /** @var Quote $totals */
        return $totals;
    }
}
