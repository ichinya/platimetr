<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Parsers\Contracts\Parser;
use Illuminate\Support\Str;

abstract class CardProvider implements CardContract
{
    protected const bool COMPARE_SUBSCRIPTIONS = true;

    /** @param non-empty-list<object> $plans */
    public function __construct(protected readonly object $provider, protected readonly array $plans) {}

    public static function slug(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    public static function initialData(): ?array
    {
        return null;
    }

    public static function sync(CardWriter $writer, ?Parser $parser): void {}

    /** @return array<string,mixed> */
    public function page(): array
    {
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
            'rate_label' => $first->quote?->effective_at ?? 'Курс не указан',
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

    /** @return array<string,mixed> */
    protected function calculatorPlan(object $plan): array
    {
        $fees = $plan->fees;
        $limits = $plan->limits;
        $issue = $fees['issue'] ?? null;
        $purchase = $fees['purchase'] ?? null;
        $maintenance = $fees['maintenance'] ?? null;
        $data = [
            'id' => $plan->slug, 'service' => $this->provider->slug,
            'provider' => $this->provider->name, 'plan' => $plan->name,
            'network' => $plan->network, 'currency' => $plan->currency,
            'country' => $plan->issuer_country, 'billingCountry' => $plan->billing_country,
            'lifeMonths' => $plan->validity_months, 'walletSupport' => $this->wallet($plan),
            'sourceUrl' => $plan->source_url, 'rate' => $this->rate($plan),
            'issueRub' => $issue ? ($issue->currency === 'RUB' ? $issue->fixed_minor / 100 : 0) : null,
            'issueUsd' => $issue ? ($issue->currency === 'USD' ? $issue->fixed_minor / 100 : 0) : null,
            'purchaseFeeUsd' => $purchase ? $purchase->fixed_minor / 100 : null,
            'purchasePercent' => $purchase ? $purchase->fee_bps / 100 : null,
            'monthlyUsd' => $maintenance?->currency === 'USD' ? $maintenance->fixed_minor / 100 : null,
            'topupPercent' => isset($fees['topup']) ? $fees['topup']->fee_bps / 100 : null,
            'transferPercent' => isset($fees['transfer']) ? $fees['transfer']->fee_bps / 100 : null,
            'minBankFeeRub' => ($fees['topup']->minimum_fee_minor ?? 0) / 100,
            'minTransferUsd' => $this->minor($limits['transfer.operation']->minimum_minor ?? null),
            'minFundingRub' => $this->minor($limits['topup.operation']->minimum_minor ?? null),
            'monthlyLimitUsd' => $this->minor($limits['purchase.month']->maximum_minor ?? null),
            'conversionFeeUsd' => ($fees['conversion']->fixed_minor ?? 0) / 100,
            'conversionBps' => $fees['conversion']->fee_bps ?? 0,
        ];
        foreach (['inactive' => 'inactiveMonthlyUsd', 'after_first_year' => 'afterFirstYearMonthlyUsd'] as $condition => $field) {
            if (isset($fees['maintenance.'.$condition])) {
                $data[$field] = $fees['maintenance.'.$condition]->fixed_minor / 100;
            }
        }

        return $data + $plan->options + [
            'compareSubscriptions' => static::COMPARE_SUBSCRIPTIONS,
            'featured' => $plan === $this->plans[0],
            'notes' => [],
        ];
    }

    protected function rate(object $plan): ?float
    {
        return $plan->quote ? $plan->quote->rub_ten_thousandths / (10000 * $plan->quote->nominal) : null;
    }

    protected function minor(?int $minor): ?float
    {
        return $minor === null ? null : $minor / 100;
    }

    protected function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ' '), '0'), ',');
    }

    private function wallet(object $plan): ?bool
    {
        if ($plan->apple_pay === null || $plan->google_pay === null) {
            return null;
        }

        return $plan->apple_pay && $plan->google_pay;
    }

    protected function charge(?object $fee, bool $freeLabel = false): string
    {
        if (! $fee) {
            return 'Нет данных';
        }
        if ($fee->fixed_minor === 0 && $fee->fee_bps === 0 && $freeLabel) {
            return 'Бесплатно';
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

    /** @return array{id:string,name:string,issue:string,purchase:string,wallet:?bool,rows:array<string,string>} */
    protected function tariff(object $plan): array
    {
        $wallet = $this->wallet($plan);
        $maintenance = $plan->fees['maintenance'] ?? null;
        $rows = [
            'Обслуживание' => $this->charge($maintenance, true).($maintenance?->fixed_minor ? '/мес.' : ''),
            'За покупку' => $this->charge($plan->fees['purchase'] ?? null),
        ];
        if (isset($plan->limits['purchase.month']->maximum_minor)) {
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

    /** @return array<string,string> */
    protected function paymentDetails(object $plan): array
    {
        return [];
    }
}
