<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use Illuminate\Support\Carbon;

/**
 * @phpstan-import-type Plan from CardContract
 * @phpstan-import-type Provider from CardContract
 */
final class AltynSnapshot
{
    /**
     * @param  Plan  $plan
     * @param  Provider  $provider
     * @return array{checked_on:string,terms:array<string,mixed>}|null
     */
    public static function read(object $plan, object $provider): ?array
    {
        if ($plan->details === null) {
            return null;
        }
        /** @var array<string,array<string,mixed>> $terms */
        $terms = json_decode($plan->details, true, flags: JSON_THROW_ON_ERROR);
        $required = ['issue', 'maintenance', 'purchase', 'topup', 'withdrawal', 'transfer', 'stablecoin_withdrawal'];
        if (array_diff($required, array_keys($plan->fees)) !== []) {
            return null;
        }
        foreach (['issue', 'maintenance'] as $operation) {
            $terms[$operation]['kopecks'] = $plan->fees[$operation]->fixed_minor;
        }
        foreach (['purchase', 'topup', 'withdrawal', 'transfer', 'stablecoin_withdrawal'] as $operation) {
            $terms[$operation]['bps'] = $plan->fees[$operation]->fee_bps;
        }
        foreach (AltynImport::LIMITS as $field => $period) {
            $limit = $plan->limits['purchase.'.$period] ?? null;
            if ($limit) {
                $terms['limits'][$field] = $limit->unlimited || $limit->maximum_minor === null ? null : intdiv($limit->maximum_minor, 100);
            }
        }
        if (! isset($terms['limits']['per_payment_usd']) || ! array_key_exists('per_day_usd', $terms['limits'])) {
            return null;
        }
        $terms['card'] += array_filter([
            'country' => $plan->issuer_country, 'currency' => $plan->currency, 'issuer' => $plan->issuer,
            'nfc' => $plan->apple_pay && $plan->google_pay ? true : null,
        ], static fn (mixed $value): bool => $value !== null);
        if ($provider->verification_details !== null) {
            $terms['verification'] = json_decode($provider->verification_details, true, flags: JSON_THROW_ON_ERROR);
        }
        if ($provider->wallet_operator !== null) {
            $terms['wallet_bank']['name'] = $provider->wallet_operator;
            $terms['wallet_bank']['country'] = $provider->wallet_country;
        }

        return ['checked_on' => Carbon::parse($plan->checked_at)->format('d.m.Y'), 'terms' => $terms];
    }
}
