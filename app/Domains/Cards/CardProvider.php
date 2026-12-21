<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Cards\Contracts\CardContract;
use Illuminate\Support\Str;

/**
 * @phpstan-import-type CardFee from CardContract
 * @phpstan-import-type Plan from CardContract
 * @phpstan-import-type Provider from CardContract
 */
abstract class CardProvider implements CardContract
{
    protected const bool COMPARE_SUBSCRIPTIONS = true;

    /**
     * @param  Provider  $provider
     * @param  non-empty-list<Plan>  $plans
     */
    public function __construct(protected readonly object $provider, protected readonly array $plans) {}

    public static function slug(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    /** @return array<string,mixed> */
    public function page(): array
    {
        /** @var array{additional_details?:array<string,string>,sources?:array<string,string>,...<string,mixed>} $profile */
        $profile = json_decode($this->provider->profile, true, flags: JSON_THROW_ON_ERROR);
        $first = $this->plans[0];
        $rate = $this->rate($first);

        return [
            'slug' => $this->provider->slug,
            'name' => $this->provider->name,
            'country' => $first->issuer_country ?? 'Не указана',
            'rate' => $rate === null ? 'Нет данных' : number_format($rate, 2, ',', ' ').' ₽/$',
            'plans' => array_map($this->tariff(...), $this->plans),
            'details' => $this->paymentDetails($first) + ($profile['additional_details'] ?? []),
        ] + $profile + [
            'description' => $this->provider->name,
            'checked' => 'Условия на '.$first->checked_at,
            'rate_label' => $first->quote->effective_at ?? 'Курс не указан',
            'rate_note' => 'Перед оплатой уточните курс у провайдера.',
            'bank' => $first->issuer ?? 'Не указан',
            'billing' => 'Уточните реквизиты у провайдера.',
            'wallet_note' => '',
            'sources' => $first->source_url ? ['Условия карты' => $first->source_url] : [],
        ];
    }

    public function calculatorData(array $rates): array
    {
        return ['cardPlans' => array_map($this->calculatorPlan(...), $this->plans)];
    }

    /**
     * @param  Plan  $plan
     * @return array<string,mixed>
     */
    protected function calculatorPlan(object $plan): array
    {
        $data = [
            'id' => $plan->slug, 'service' => $this->provider->slug,
            'provider' => $this->provider->name, 'plan' => $plan->name,
            'network' => $plan->network, 'currency' => $plan->currency,
            'country' => $plan->issuer_country, 'billingCountry' => $plan->billing_country,
            'lifeMonths' => $plan->validity_months, 'walletSupport' => self::wallet($plan),
            'sourceUrl' => $plan->source_url, 'rate' => $this->rate($plan),
        ];

        return $data + self::calculatorAmounts($plan) + $plan->options + [
            'compareSubscriptions' => static::COMPARE_SUBSCRIPTIONS,
            'featured' => $plan === $this->plans[0],
            'notes' => [],
        ];
    }

    /**
     * @param  Plan  $plan
     */
    protected function rate(object $plan): ?float
    {
        return $plan->quote ? $plan->quote->rub_ten_thousandths / (10_000 * $plan->quote->nominal) : null;
    }

    /**
     * @param  Plan  $plan
     * @return array<string,int|float|null>
     */
    private static function calculatorAmounts(object $plan): array
    {
        $fees = $plan->fees;
        $limits = $plan->limits;
        $issue = $fees['issue'] ?? null;
        $purchase = $fees['purchase'] ?? null;
        $maintenance = $fees['maintenance'] ?? null;
        $data = [
            'issueRub' => self::issueFee($issue, 'RUB'),
            'issueUsd' => self::issueFee($issue, 'USD'),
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
            if (! isset($fees['maintenance.'.$condition])) {
                continue;
            }

            $data[$field] = $fees['maintenance.'.$condition]->fixed_minor / 100;
        }

        return $data;
    }

    private static function minor(?int $minor): ?float
    {
        return $minor === null ? null : $minor / 100;
    }

    protected function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ' '), '0'), ',');
    }

    /** @param CardFee|null $fee */
    protected function charge(?object $fee, ?string $zeroLabel = null): string
    {
        if (! $fee) {
            return 'Нет данных';
        }
        if ($fee->fixed_minor === 0 && $fee->fee_bps === 0 && $zeroLabel !== null) {
            return $zeroLabel;
        }
        $parts = [];
        if ($fee->fixed_minor || ! $fee->fee_bps) {
            $parts[] = number_format($fee->fixed_minor / 100, $fee->fixed_minor % 100 ? 2 : 0, ',', ' ').($fee->currency === 'RUB' ? ' ₽' : ' $');
        }
        if ($fee->fee_bps) {
            $parts[] = $this->number($fee->fee_bps / 100).'%';
        }

        return implode(' + ', $parts);
    }

    /** @param CardFee|null $fee */
    private static function issueFee(?object $fee, string $currency): ?float
    {
        if ($fee === null) {
            return null;
        }

        return $fee->currency === $currency ? $fee->fixed_minor / 100 : 0;
    }

    /**
     * @param  Plan  $plan
     */
    private static function wallet(object $plan): ?bool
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
    protected function tariff(object $plan): array
    {
        $wallet = self::wallet($plan);
        $maintenance = $plan->fees['maintenance'] ?? null;
        $rows = [
            'Обслуживание' => $this->charge($maintenance, zeroLabel: 'Бесплатно').($maintenance?->fixed_minor ? '/мес.' : ''),
            'За покупку' => $this->charge($plan->fees['purchase'] ?? null),
        ];
        if (($plan->limits['purchase.month']->maximum_minor ?? null) !== null) {
            $rows['Покупки в месяц'] = 'до '.$this->number($plan->limits['purchase.month']->maximum_minor / 100).' $';
        }
        $rows['Apple Pay и Google Pay'] = match ($wallet) {
            true => 'Да',
            false => 'Нет',
            null => 'Уточняется',
        };

        return [
            'id' => $plan->slug, 'name' => $plan->name,
            'issue' => $this->charge($plan->fees['issue'] ?? null),
            'purchase' => $rows['За покупку'], 'wallet' => $wallet, 'rows' => $rows,
        ];
    }

    /**
     * @param  Plan  $plan
     * @return array<string,string>
     */
    protected function paymentDetails(object $plan): array
    {
        return [];
    }
}
