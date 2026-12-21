<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Cards\Contracts\CardContract;
use App\Domains\Cards\Data\CardAmountsData;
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
        $updates = [];
        foreach ($this->plans as $plan) {
            if (! isset($plan->options['manualCheckedAt'])) {
                continue;
            }

            $updates[] = $plan->checked_at;
        }
        if ($updates !== []) {
            $profile['checked'] = 'Последнее изменение тарифов · '.max($updates);
            $profile['rate_label'] = $first->name.' · '.($first->quote->effective_at ?? 'Курс не указан');
            $profile['rate_note'] = 'Указан курс для тарифа «'.$first->name.'». Проверьте курс своего тарифа перед пополнением.';
        }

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
            'sourceUrl' => $plan->source_url,
        ];

        if (isset($plan->options['manualCheckedAt'])) {
            $data['dateLabel'] = 'Условия на '.$plan->checked_at;
            $data['sourceLabel'] = 'Ручная проверка · '.$this->provider->name;
            $data['rateLabel'] = $plan->quote->effective_at ?? 'Курс не указан';
            $data['notes'] = ['Перед пополнением проверьте курс в личном кабинете.'];
        }

        return $data + (new CardAmountsData($plan))->toArray() + $plan->options + [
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
        if (isset($plan->options['manualCheckedAt'])) {
            $rate = $this->rate($plan);
            $rows['Курс доллара'] = $rate === null ? 'Нет данных' : rtrim(rtrim(number_format($rate, 4, ',', ' '), '0'), ',').' ₽/$';
            $rows['Пополнение'] = $this->charge($plan->fees['topup'] ?? null, zeroLabel: 'Без комиссии');
        }
        foreach (['operation' => 'За одну оплату', 'day' => 'Покупки в сутки', 'month' => 'Покупки в месяц'] as $period => $label) {
            $limit = $plan->limits['purchase.'.$period] ?? null;
            if ($limit === null) {
                continue;
            }

            $rows[$label] = match (true) {
                $limit->maximum_minor !== null => 'до '.$this->number($limit->maximum_minor / 100).' $',
                (bool) $limit->unlimited => 'Без ограничений',
                default => 'Нет данных',
            };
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
