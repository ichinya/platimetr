<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Parsers\Contracts\Parser;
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

    public static function initialData(): ?array
    {
        return null;
    }

    public static function sync(CardWriter $writer, ?Parser $parser): void {}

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
            'lifeMonths' => $plan->validity_months, 'walletSupport' => CardTariff::wallet($plan),
            'sourceUrl' => $plan->source_url, 'rate' => $this->rate($plan),
        ];

        return $data + CardAmounts::forPlan($plan) + $plan->options + [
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
        return CardCharges::number($value);
    }

    /** @param CardFee|null $fee */
    protected function charge(?object $fee, bool $freeLabel = false): string
    {
        return CardCharges::charge($fee, $freeLabel);
    }

    /**
     * @param  Plan  $plan
     * @return array{id:string,name:string,issue:string,purchase:string,wallet:?bool,rows:array<string,string>}
     */
    protected function tariff(object $plan): array
    {
        return CardTariff::tariff($plan);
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
