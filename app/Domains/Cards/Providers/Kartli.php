<?php

declare(strict_types=1);

namespace App\Domains\Cards\Providers;

use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
use App\Domains\Cards\Data\CardData;
use App\Domains\Cards\Data\CardFeesData;
use App\Domains\Cards\Data\CardFundingData;
use App\Domains\Cards\Data\CardOptionsData;
use App\Domains\Cards\Data\CardSourceData;
use App\Domains\Cards\Data\CardTopUpData;
use App\Domains\Cards\Data\CardUpdateData;
use Illuminate\Support\Carbon;
use UnexpectedValueException;

/**
 * @phpstan-import-type Plan from \App\Domains\Cards\Contracts\CardContract
 * @phpstan-import-type Snapshot from CardUpdateData
 *
 * @phpstan-type Tariff array{
 *     issue_kop:int, months:int, free_reissue:bool, wallets:bool, monthly_limit_cents:int, maintenance_cents:int,
 *     after_year_cents:?int, inactive_cents:int, purchase_cents:int, verification_cents:int, verification_required?:bool,
 *     decline_cents:int, conversion_cents:int, conversion_bps:int
 * }
 * @phpstan-type Funding array{minimum_kop:int,day_kop:int,verified_day_kop:int,month_kop:int,fee_bps:int,refund_bps:int,refund_min_cents:int}
 */
final class Kartli extends CardProvider
{
    public const int USD_MARKUP_BPS = 1_600;

    protected const string EXAMPLE_RATE_LABEL = 'Пример · октябрь 2026 · видео о тарифе «Для подписок»';

    private const string TARIFFS_URL = 'https://kartli.io/tarify/';

    public static function service(): array
    {
        return [
            'name' => 'Kartli',
            'url' => self::TARIFFS_URL,
            'profile' => self::profile(),
        ];
    }

    public static function sync(CardWriter $writer, array $service, CardUpdateData $update): void
    {
        $snapshot = $update->tariffs;
        if ($snapshot === null) {
            foreach (self::plans() as $plan) {
                $writer->ensurePlan($service, $plan);
            }

            return;
        }

        $date = $snapshot['checked_on'];
        $checked = (Carbon::createFromFormat('!d.m.Y', $date) ?? throw new UnexpectedValueException('Некорректная дата.'))->toDateString();
        /** @var Funding $funding */
        $funding = $snapshot['terms']['funding'];
        foreach (self::plans() as $definition) {
            $slug = $definition->slug;
            /** @var Tariff $terms */
            $terms = $snapshot['terms'][$slug];
            $plan = $writer->ensurePlan($service, self::card($definition, $terms, $funding, $snapshot),
                checkedOn: $checked, verificationRequired: $terms['verification_required'] ?? null);
            $writer->fee($plan->id, $plan->source_id, 'verification', 'USD', $terms['verification_cents']);
            $writer->fee($plan->id, $plan->source_id, 'decline', 'USD', $terms['decline_cents']);
            $premium = $slug === 'kartli-premium';
            $writer->fee($plan->id, $plan->source_id, 'refund', 'USD', bps: $premium ? 0 : $funding['refund_bps'], minimum: $premium ? null : $funding['refund_min_cents']);
            $writer->limit($plan->id, $plan->source_id, $checked, 'topup', 'day', 'RUB', null, $funding['day_kop']);
            $writer->limit($plan->id, $plan->source_id, $checked, 'topup_verified', 'day', 'RUB', null, $funding['verified_day_kop']);
            $writer->limit($plan->id, $plan->source_id, $checked, 'topup', 'month', 'RUB', null, $funding['month_kop']);
        }
    }

    /**
     * @param  Tariff  $terms
     * @param  Funding  $funding
     * @param  Snapshot  $snapshot
     */
    private static function card(CardData $definition, array $terms, array $funding, array $snapshot): CardData
    {
        $date = $snapshot['checked_on'];
        $renewal = $terms['free_reissue'] ? 0 : null;

        return new CardData(
            slug: $definition->slug,
            name: $definition->name,
            country: $definition->country,
            network: $definition->network,
            walletSupport: $terms['wallets'],
            lifeMonths: $terms['months'],
            fees: new CardFeesData(
                issueRub: $terms['issue_kop'] / 100,
                purchaseFeeUsd: $terms['purchase_cents'] / 100,
                monthlyUsd: $terms['maintenance_cents'] / 100,
                inactiveMonthlyUsd: $terms['inactive_cents'] / 100,
                afterFirstYearMonthlyUsd: $terms['after_year_cents'] === null ? null : $terms['after_year_cents'] / 100,
                conversionBps: $terms['conversion_bps'],
                conversionFeeUsd: $terms['conversion_cents'] / 100,
                monthlyLimitUsd: $terms['monthly_limit_cents'] / 100,
            ),
            funding: new CardFundingData(
                topupPercent: $funding['fee_bps'] / 100, transferPercent: 0,
                minFundingRub: $funding['minimum_kop'] / 100,
                rate: $definition->funding->rate, rateDate: $definition->funding->rateDate,
            ),
            options: new CardOptionsData(
                color: $definition->options->color,
                source: new CardSourceData(
                    sourceUrl: $snapshot['source_url'],
                    termsCheckedOn: $date,
                    dateLabel: 'Тарифы Kartli · '.$date,
                    rateIsEstimated: true,
                ),
                topUp: new CardTopUpData(directToCard: true),
                notes: ['Курс для вашего тарифа проверьте перед пополнением в кабинете Kartli.'],
                freeIssueCalendarMonth: true,
                freeActiveFirstYear: $terms['after_year_cents'] !== null,
                renewalRub: $renewal,
                renewalUsd: $renewal,
            ),
        );
    }

    /** @param Plan $plan */
    protected function calculatorPlan(object $plan): array
    {
        $data = parent::calculatorPlan($plan);
        if ($plan->quote?->kind === 'estimate' && $plan->options->source->termsCheckedOn === null) {
            $data['dateLabel'] = 'Условия на '.$plan->checked_at;
            $data['notes'] = ['Точный курс проверьте в кабинете Kartli перед пополнением.'];
            if ($plan->options->freeActiveFirstYear) {
                $data['notes'][] = 'В расчёте для существующей карты принят возраст менее года.';
            }
        }
        $day = $plan->limits['topup.day']->maximum_minor ?? null;
        $verifiedDay = $plan->limits['topup_verified.day']->maximum_minor ?? null;
        $month = $plan->limits['topup.month']->maximum_minor ?? null;
        $data['dailyFundingRub'] = $verifiedDay === null ? null : $verifiedDay / 100;
        $data['monthlyFundingRub'] = $month === null ? null : $month / 100;
        if ($day !== null) {
            $data['fundingWarningRub'] = $day / 100;
            $data['fundingWarning'] = 'Лимиты пополнения Kartli. '.implode('. ', $this->fundingLimits($plan)).'.';
        }

        return $data;
    }

    /** @param Plan $plan
     * @return array<string,string>
     */
    private function fundingLimits(object $plan): array
    {
        $limits = [];
        foreach (['topup.day' => 'В сутки без подтверждения телефона', 'topup_verified.day' => 'В сутки с подтверждением', 'topup.month' => 'В месяц'] as $key => $label) {
            $max = $plan->limits[$key]->maximum_minor ?? null;
            if ($max === null) {
                continue;
            }
            $limits[$label] = $label.' до '.$this->number($max / 100).' ₽';
        }

        return $limits;
    }

    protected function verificationLabel(?bool $required): ?string
    {
        return $required === false ? 'При регистрации не нужна · вход через Telegram' : parent::verificationLabel($required);
    }

    protected function servicePage(): array
    {
        /** @var array{sources:array<string,string>,...<string,mixed>} $page */
        $page = parent::servicePage();
        if (in_array(false, array_column($this->plans, 'verification_required'), true)) {
            $page['verification_note'] = 'В отдельных случаях эмитент может запросить дополнительные данные для проверки личности.';
        }
        $page['sources']['Как узнать курс Kartli'] = 'https://kartli.io/blog/kurs-popolneniya-otkuda-raznica/';
        if ($this->plans[0]->options->source->termsCheckedOn !== null) {
            $page['source_note'] = 'Проверяем тарифы и лимиты по таблице Kartli. Курс пополнения сервис показывает в личном кабинете.';
            $page['details'] = $this->paymentDetails($this->plans[0]) + ['Лимиты пополнения' => implode('. ', $this->fundingLimits($this->plans[0]))];
        }

        $page['rate_note'] = 'Точный курс и сумму в долларах Kartli показывает перед подтверждением пополнения в личном кабинете.';
        if ($this->isExampleRate($this->plans[0])) {
            $page['rate_note'] = 'В ролике за октябрь 2026 года показан курс тарифа «Для подписок». Для остальных тарифов он взят для примера. Точный курс виден в кабинете Kartli перед подтверждением пополнения.';
            $page['sources']['Пример пополнения Kartli'] = 'https://www.youtube.com/watch?v=8Mj1KhE1Spg';
        }

        return $page;
    }

    /** @return array<string,mixed> */
    private static function profile(): array
    {
        return [
            'description' => 'Три виртуальные карты в долларах. Сравните тарифы для регулярных подписок, поездок и крупных покупок.',
            'checked' => 'Вручную · 19.12.2026',
            'rate_label' => 'Пример · октябрь 2026',
            'rate_note' => 'В расчёте для всех тарифов взят курс из примера «Для подписок». Свой курс Kartli показывает перед пополнением и фиксирует примерно на 20 минут.',
            'wallet_note' => 'Месяц выпуска бесплатный на всех тарифах. Для расчёта обслуживания активным считается месяц с покупками.',
            'billing' => 'После выпуска откройте «Биллинговый адрес» в кабинете Kartli. Скопируйте страну, город, улицу и индекс для своей карты.',
            'bank' => 'В оферте указан иностранный эмитент. Его название и адрес офиса не опубликованы.',
            'sources' => [
                'Тарифы Kartli' => self::TARIFFS_URL,
                'Правила и комиссии' => 'https://kartli.io/legal/rules/',
                'Эмитент и страна выпуска' => 'https://kartli.io/legal/offer/',
                'Где найти адрес' => 'https://kartli.io/help/services/billing-address/',
            ],
            'additional_details' => [
                'Проверка при привязке' => '0,25 $, на Premium бесплатно',
                'Отклонённая операция' => '0,50 $, на Premium бесплатно',
                'Возврат остатка при закрытии' => '10%, минимум 3 $. На Premium бесплатно',
            ],
        ];
    }

    /** @return non-empty-list<CardData> */
    private static function plans(): array
    {
        $common = [
            'country' => 'Сингапур', 'network' => 'Visa', 'lifeMonths' => 36,
            'funding' => new CardFundingData(
                minFundingRub: 1500, rate: 95.75, rateDate: '2026-10', topupPercent: 0, transferPercent: 0,
            ),
        ];

        return [
            new CardData(
                ...$common,
                slug: 'kartli-basic',
                name: 'Для подписок',
                walletSupport: false,
                fees: new CardFeesData(
                    issueRub: 990,
                    purchaseFeeUsd: 0.25,
                    monthlyUsd: 1,
                    inactiveMonthlyUsd: 2,
                    conversionBps: 110,
                    conversionFeeUsd: 0.5,
                    monthlyLimitUsd: 10_000,
                ),
                options: new CardOptionsData(
                    color: '#4165ad',
                    source: new CardSourceData(
                        sourceUrl: 'https://kartli.io/legal/rules/',
                        sourceLabel: 'Правила Kartli · 18.12.2026',
                        dateLabel: 'Курс из видео · октябрь 2026',
                    ),
                    topUp: new CardTopUpData(directToCard: true),
                    notes: [
                        'Курс взят из исторического примера пополнения.',
                    ],
                    freeIssueCalendarMonth: true,
                ),
            ),
            new CardData(
                ...$common,
                slug: 'kartli-travel',
                name: 'Для путешествий',
                walletSupport: true,
                fees: new CardFeesData(
                    issueRub: 2990,
                    purchaseFeeUsd: 0.25,
                    monthlyUsd: 0,
                    inactiveMonthlyUsd: 1,
                    afterFirstYearMonthlyUsd: 1,
                    conversionBps: 110,
                    conversionFeeUsd: 0.5,
                    monthlyLimitUsd: 50_000,
                ),
                options: new CardOptionsData(
                    color: '#303845',
                    source: new CardSourceData(
                        sourceUrl: self::TARIFFS_URL,
                        sourceLabel: 'Тарифы Kartli · 18.12.2026',
                        dateLabel: 'Курс из видео · допущение',
                    ),
                    topUp: new CardTopUpData(directToCard: true),
                    notes: [
                        'Курс для примера перенесён с базового тарифа.',
                        'В расчёте для существующей карты принят возраст менее года.',
                    ],
                    freeActiveFirstYear: true,
                    renewalRub: 0,
                    renewalUsd: 0,
                ),
            ),
            new CardData(
                ...$common,
                slug: 'kartli-premium',
                name: 'Premium',
                walletSupport: true,
                fees: new CardFeesData(
                    issueRub: 9990,
                    purchaseFeeUsd: 0,
                    monthlyUsd: 0,
                    monthlyLimitUsd: 200_000,
                ),
                options: new CardOptionsData(
                    color: '#b98b2e',
                    source: new CardSourceData(
                        sourceUrl: self::TARIFFS_URL,
                        sourceLabel: 'Тарифы Kartli · 18.12.2026',
                        dateLabel: 'Курс из видео · допущение',
                    ),
                    topUp: new CardTopUpData(directToCard: true),
                    notes: [
                        'Курс для примера перенесён с базового тарифа.',
                    ],
                    renewalRub: 0,
                    renewalUsd: 0,
                ),
            ),
        ];
    }

    /**
     * @param  Plan  $plan
     */
    protected function tariff(object $plan): array
    {
        $tariff = parent::tariff($plan);
        $tariff['rows']['Верификация'] = $this->verificationLabel($plan->verification_required) ?? 'Уточняется';
        if ($plan->options->freeActiveFirstYear) {
            $tariff['rows']['Обслуживание'] = 'Первый год бесплатно, далее '.$this->charge($plan->fees['maintenance.after_first_year'] ?? null).'/мес.';
        }
        $tariff['rows']['Месяц без покупок'] = $this->charge($plan->fees['maintenance.inactive'] ?? $plan->fees['maintenance'] ?? null, zeroLabel: 'Бесплатно');
        $tariff['rows']['Оплата не в USD'] = $this->charge($plan->fees['conversion'] ?? null, zeroLabel: 'Без доплаты');

        if (isset($plan->fees['verification'], $plan->fees['decline'])) {
            $tariff['rows']['Проверка при привязке'] = $this->charge($plan->fees['verification'], zeroLabel: 'Бесплатно');
            $tariff['rows']['Отклонённая операция'] = $this->charge($plan->fees['decline'], zeroLabel: 'Бесплатно');
        }

        $refund = $plan->fees['refund'] ?? null;
        if ($refund !== null) {
            $tariff['rows']['Возврат остатка при закрытии'] = $this->charge($refund, zeroLabel: 'Бесплатно')
                .($refund->minimumFeeMinor ? ', минимум '.$this->number($refund->minimumFeeMinor / 100).' $' : '');
            $tariff['rows']['После окончания срока'] = $plan->options->renewalRub === 0
                ? 'Бесплатный перевыпуск' : 'Закрытие с возвратом остатка';
        }

        return $tariff;
    }

    /**
     * @param  Plan  $plan
     */
    protected function paymentDetails(object $plan): array
    {
        $minimum = $plan->limits['topup.operation']->minimum_minor ?? null;
        $fee = $plan->fees['topup'] ?? null;

        return [
            'Пополнение' => 'СБП'.($minimum ? ' от '.$this->number($minimum / 100).' ₽' : '')
                .', '.$this->charge($fee, zeroLabel: 'без отдельной комиссии'),
            'Срок действия' => $plan->validity_months ? $plan->validity_months.' месяцев' : 'Уточняется',
        ];
    }
}
