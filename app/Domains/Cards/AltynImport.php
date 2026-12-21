<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Parsers\Cards\AltynCardSnapshot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** @phpstan-import-type Terms from \App\Domains\Cards\Providers\Altyn */
final class AltynImport
{
    public const array LIMITS = ['per_payment_usd' => 'operation', 'per_day_usd' => 'day', 'per_month_usd' => 'month'];

    /** @param object{id:int,provider_id:int,source_id:int} $plan */
    public static function syncTerms(object $plan, CardWriter $writer, AltynCardSnapshot $snapshots): void
    {
        $snapshot = $snapshots->latest();
        if (! $snapshot) {
            return;
        }

        /** @var Terms $terms */
        $terms = $snapshot['terms'];
        $checked = (Carbon::createFromFormat('!d.m.Y', $snapshot['checked_on']) ?? throw new \UnexpectedValueException('Некорректная дата.'))->toDateString();
        DB::table('card_providers')->where('id', $plan->provider_id)->update([
            'wallet_operator' => $terms['wallet_bank']['name'] ?? null,
            'wallet_country' => $terms['wallet_bank']['country'] ?? null,
            'verification_details' => isset($terms['verification']) ? json_encode($terms['verification'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
        ]);

        self::syncLimits($plan, $writer, $checked, $terms['limits']);
        /** @var array<string,array{kopecks:int}> $fixed */
        $fixed = array_intersect_key($terms, array_flip(['issue', 'maintenance']));
        foreach ($fixed as $operation => $fee) {
            $writer->fee($plan->id, $plan->source_id, $operation, 'RUB', $fee['kopecks']);
            unset($terms[$operation]);
        }
        /** @var array<string,array{bps:int,...}> $percentages */
        $percentages = array_intersect_key($terms, array_flip(['purchase', 'topup', 'withdrawal', 'transfer', 'stablecoin_withdrawal']));
        foreach ($percentages as $operation => $fee) {
            $writer->fee($plan->id, $plan->source_id, $operation, 'RUB', bps: $fee['bps']);
            unset($fee['bps']);
            $terms[$operation] = $fee;
        }

        $card = $terms['card'];
        unset($terms['limits'], $terms['verification'], $terms['wallet_bank']['name'], $terms['wallet_bank']['country'],
            $terms['card']['issuer'], $terms['card']['currency'], $terms['card']['country'], $terms['card']['nfc']);
        DB::table('card_plans')->where('id', $plan->id)->update([
            'issuer' => $card['issuer'] ?? null, 'issuer_country' => $card['country'], 'billing_country' => $card['country'],
            'currency' => $card['currency'], 'apple_pay' => $card['nfc'] ?? null, 'google_pay' => $card['nfc'] ?? null,
            'checked_at' => $checked, 'details' => json_encode($terms, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    /**
     * @param  object{id:int,provider_id:int,source_id:int}  $plan
     * @param  array<string,?int>  $limits
     */
    private static function syncLimits(object $plan, CardWriter $writer, string $checked, array $limits): void
    {
        foreach (self::LIMITS as $field => $period) {
            if (array_key_exists($field, $limits)) {
                $max = $limits[$field];
                $writer->limit($plan->id, $plan->source_id, $checked, 'purchase', $period, 'USD', null, $max === null ? null : $max * 100);
            } else {
                DB::table('card_limits')->where(['card_plan_id' => $plan->id, 'operation' => 'purchase', 'period' => $period, 'currency' => 'USD', 'method' => '*'])->delete();
            }
        }
    }
}
