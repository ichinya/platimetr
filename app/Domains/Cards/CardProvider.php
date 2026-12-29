<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Cards\Contracts\CardContract;
use App\Domains\Cards\Data\CardAmountsData;
use App\Domains\Cards\Data\CardFeeData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @phpstan-import-type Plan from CardContract
 * @phpstan-import-type Provider from CardContract
 */
abstract class CardProvider implements CardContract
{
    protected const string EXAMPLE_RATE_LABEL = '';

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

    public function page(?bool $verificationRequired = null): ?array
    {
        $selected = [];
        $mixedVerification = false;
        foreach ($this->plans as $plan) {
            $required = $plan->verification_required;
            if ($required !== $this->plans[0]->verification_required) {
                $mixedVerification = true;
            }
            if ($verificationRequired === null || $required === $verificationRequired) {
                $selected[] = $plan;
            }
        }
        if ($selected === []) {
            return null;
        }

        $provider = count($selected) === count($this->plans) ? $this : new static($this->provider, $selected);

        return ['mixed_verification' => $mixedVerification] + $provider->servicePage();
    }

    /** @return array<string,mixed> */
    protected function servicePage(): array
    {
        /** @var array{additional_details?:array<string,string>,sources?:array<string,string>,...<string,mixed>} $profile */
        $profile = json_decode($this->provider->profile, true, flags: JSON_THROW_ON_ERROR);
        $first = $this->plans[0];
        $rate = $this->rate($first);
        if ($first->options->source->termsCheckedOn !== null) {
            $profile['checked'] = 'Автопроверка · '.$first->options->source->termsCheckedOn;
            $profile['rate_label'] = 'Примерный курс · '.self::rateDate($first->quote?->effective_at);
        }
        $estimatedOn = self::estimatedOn($first);
        if ($estimatedOn !== null) {
            $profile['rate_heading'] = 'Примерный курс';
            $profile['rate_label'] = $estimatedOn;
            $profile['sources']['Курс Банка России'] = self::officialRateUrl($estimatedOn);
        }
        if ($this->isExampleRate($first)) {
            $profile['rate_heading'] = 'Архивный курс';
            $profile['rate_label'] = static::EXAMPLE_RATE_LABEL;
        }
        $rateDate = self::manualRateDate($first);
        if ($rateDate !== null) {
            $profile['rate_label'] = $first->name.' · '.$rateDate;
            $profile['rate_note'] = 'Перед пополнением уточните курс своего тарифа.';
        }

        $verification = array_unique(array_map($this->verificationLabel(...), array_column($this->plans, 'verification_required')));

        return [
            'slug' => $this->provider->slug,
            'name' => $this->provider->name,
            'verification_label' => count($verification) === 1 ? ($verification[0] ?? 'Уточняется') : 'Зависит от карты',
            'country' => $first->issuer_country ?? 'Не указана',
            'rate' => $rate === null ? 'Нет данных' : ($estimatedOn !== null ? '≈ ' : '').number_format($rate, 2, ',', ' ').' ₽/$',
            'plans' => array_map($this->tariff(...), $this->plans),
            'details' => $this->paymentDetails($first) + ($profile['additional_details'] ?? []),
        ] + $profile + [
            'description' => $this->provider->name,
            'checked' => 'Условия на '.$first->checked_at,
            'rate_label' => $first->quote ? self::rateDate($first->quote->effective_at) : 'Курс не указан',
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

    protected function verificationLabel(?bool $required): ?string
    {
        return match ($required) {
            true => 'Обязательна',
            false => 'Не требуется',
            null => null,
        };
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
            'verificationLabel' => $this->verificationLabel($plan->verification_required),
            'verificationRequired' => $plan->verification_required,
            'network' => $plan->network, 'currency' => $plan->currency,
            'country' => $plan->issuer_country, 'billingCountry' => $plan->billing_country,
            'lifeMonths' => $plan->validity_months, 'walletSupport' => self::wallet($plan),
            'sourceUrl' => $plan->source_url,
        ];

        if ($plan->options->source->termsCheckedOn !== null) {
            $data['rateLabel'] = 'примерный курс · '.self::rateDate($plan->quote?->effective_at);
        }
        $estimatedOn = self::estimatedOn($plan);
        if ($estimatedOn !== null) {
            $data['rateIsEstimated'] = true;
            $data['rateLabel'] = 'примерный курс на '.$estimatedOn;
            $data['rateSourceUrl'] = self::officialRateUrl($estimatedOn);
        }
        if ($this->isExampleRate($plan)) {
            $data['rateIsEstimated'] = true;
            $data['rateLabel'] = static::EXAMPLE_RATE_LABEL;
        }
        $rateDate = self::manualRateDate($plan);
        if ($rateDate !== null) {
            $data['rateLabel'] = $rateDate;
            $data['dateLabel'] = 'Условия на '.$plan->checked_at;
            $data['notes'] = ['Перед пополнением проверьте курс в личном кабинете.'];
        }

        return $data + (new CardAmountsData($plan))->toArray() + $plan->options->toArray($this->provider->name) + [
            'compareSubscriptions' => static::COMPARE_SUBSCRIPTIONS,
            'featured' => $plan === $this->plans[0],
        ];
    }

    /** @param Plan $plan */
    private static function estimatedOn(object $plan): ?string
    {
        if (static::USD_MARKUP_BPS === null || $plan->quote?->kind !== 'estimate') {
            return null;
        }

        return Carbon::parse($plan->quote->effective_at)->format('d.m.Y');
    }

    protected static function officialRateUrl(string $date): string
    {
        return 'https://www.cbr.ru/currency_base/daily/?UniDbQuery.Posted=True&UniDbQuery.To='.$date;
    }

    /** @param Plan $plan */
    protected function isExampleRate(object $plan): bool
    {
        return static::EXAMPLE_RATE_LABEL !== '' && $plan->quote?->kind === 'card'
            && Carbon::hasFormat($plan->quote->effective_at, 'Y-m');
    }

    /** @param Plan $plan */
    private static function manualRateDate(object $plan): ?string
    {
        if ($plan->options->source->termsCheckedOn !== null || $plan->quote?->kind !== 'card') {
            return null;
        }

        $date = $plan->quote->effective_at;

        return Carbon::hasFormat($date, 'Y-m') ? null : self::rateDate($date);
    }

    private static function rateDate(?string $date): string
    {
        if ($date === null) {
            return 'нет данных';
        }

        return Carbon::hasFormat($date, 'Y-m-d H:i:s') || Carbon::hasFormat($date, 'Y-m-d')
            ? Carbon::parse($date)->format('d.m.Y') : $date;
    }

    /**
     * @param  Plan  $plan
     */
    protected function rate(object $plan): ?float
    {
        return $plan->quote ? $plan->quote->rub_ten_thousandths / (10_000 * $plan->quote->nominal) : null;
    }

    protected function number(float $value, int $decimals = 2): string
    {
        return rtrim(rtrim(number_format($value, $decimals, ',', ' '), '0'), ',');
    }

    protected function charge(?CardFeeData $fee, ?string $zeroLabel = null): string
    {
        if ($fee === null) {
            return 'Нет данных';
        }
        if ($fee->fixedMinor === 0 && $fee->feeBps === 0 && $zeroLabel !== null) {
            return $zeroLabel;
        }
        $parts = [];
        if ($fee->fixedMinor || ! $fee->feeBps) {
            $parts[] = number_format($fee->fixedAmount(), $fee->fixedMinor % 100 ? 2 : 0, ',', ' ').($fee->currency === 'RUB' ? ' ₽' : ' $');
        }
        if ($fee->feeBps) {
            $parts[] = $this->number($fee->percent()).'%';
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
     * @return array{id:string,name:string,issue:string,purchase:string,wallet:?bool,rows:array<string,string>,checked:string,source:string}
     */
    protected function tariff(object $plan): array
    {
        $wallet = self::wallet($plan);
        $maintenance = $plan->fees['maintenance'] ?? null;
        $rows = [
            'Обслуживание' => $this->charge($maintenance, zeroLabel: 'Бесплатно').($maintenance?->fixedMinor ? '/мес.' : ''),
            'За покупку' => $this->charge($plan->fees['purchase'] ?? null),
        ];
        $rate = $this->rate($plan);
        if ($plan->quote?->kind === 'card' && $rate !== null) {
            $rows[$this->isExampleRate($plan) ? 'Курс из примера' : 'Курс доллара'] = $this->number($rate, 4).' ₽/$';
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
            'checked' => $plan->options->source->termsCheckedOn ?? $plan->checked_at,
            'source' => $plan->source_url,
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
