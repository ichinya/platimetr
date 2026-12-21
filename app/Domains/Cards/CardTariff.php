<?php

declare(strict_types=1);

namespace App\Domains\Cards;

/** @phpstan-import-type Plan from CardContract */
final class CardTariff
{
    /**
     * @param  Plan  $plan
     */
    public static function wallet(object $plan): ?bool
    {
        if ($plan->apple_pay === null || $plan->google_pay === null) {
            return null;
        }

        return $plan->apple_pay && $plan->google_pay;
    }

    /**
     * @param  Plan  $plan
     * @return array{id:string,name:string,issue:string,purchase:string,wallet:?bool,rows:array<string,string>}
     */
    public static function tariff(object $plan): array
    {
        $wallet = self::wallet($plan);
        $maintenance = $plan->fees['maintenance'] ?? null;
        $rows = [
            'Обслуживание' => CardCharges::charge($maintenance, true).($maintenance?->fixed_minor ? '/мес.' : ''),
            'За покупку' => CardCharges::charge($plan->fees['purchase'] ?? null),
        ];
        if (($plan->limits['purchase.month']->maximum_minor ?? null) !== null) {
            $rows['Покупки в месяц'] = 'до '.CardCharges::number($plan->limits['purchase.month']->maximum_minor / 100).' $';
        }
        $rows['Apple Pay и Google Pay'] = match ($wallet) {
            true => 'Да',
            false => 'Нет',
            null => 'Уточняется',
        };

        return [
            'id' => $plan->slug, 'name' => $plan->name,
            'issue' => CardCharges::charge($plan->fees['issue'] ?? null),
            'purchase' => $rows['За покупку'], 'wallet' => $wallet, 'rows' => $rows,
        ];
    }
}
