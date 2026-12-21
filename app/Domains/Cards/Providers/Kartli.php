<?php

declare(strict_types=1);

namespace App\Domains\Cards\Providers;

use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
use App\Domains\Cards\Data\CardData;
use App\Domains\Cards\Data\CardFeesData;
use App\Domains\Cards\Data\CardFundingData;
use App\Parsers\Contracts\Parser;

/** @phpstan-import-type Plan from \App\Domains\Cards\Contracts\CardContract */
final class Kartli extends CardProvider
{
    public static function service(): array
    {
        return [
            'name' => 'Kartli',
            'url' => 'https://kartli.io/tarify/',
            'profile' => self::profile(),
        ];
    }

    public static function sync(CardWriter $writer, array $service, ?Parser $parser): void
    {
        foreach (self::plans() as $plan) {
            $writer->ensurePlan($service, $plan);
        }
    }

    /** @param Plan $plan */
    protected function calculatorPlan(object $plan): array
    {
        return parent::calculatorPlan($plan) + [
            'fundingWarningRub' => 10_000,
            'fundingWarning' => 'У Kartli дневной лимит пополнения 10 000 ₽ без подтверждения телефона и 100 000 ₽ с подтверждением. Месячный лимит 600 000 ₽.',
        ];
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
                'Тарифы Kartli' => 'https://kartli.io/tarify/',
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
                options: [
                    'sourceUrl' => 'https://kartli.io/legal/rules/',
                    'directToCard' => true,
                    'color' => '#4165ad',
                    'freeIssueCalendarMonth' => true,
                    'sourceLabel' => 'Правила Kartli · 18.12.2026',
                    'dateLabel' => 'Курс из видео · октябрь 2026',
                    'notes' => [
                        'Курс взят из исторического примера пополнения.',
                    ],
                ],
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
                options: [
                    'sourceUrl' => 'https://kartli.io/tarify/', 'directToCard' => true,
                    'renewalRub' => 0, 'renewalUsd' => 0,
                    'color' => '#303845',
                    'freeActiveFirstYear' => true,
                    'sourceLabel' => 'Тарифы Kartli · 18.12.2026',
                    'dateLabel' => 'Курс из видео · допущение',
                    'notes' => [
                        'Курс для примера перенесён с базового тарифа.',
                        'В расчёте для существующей карты принят возраст менее года.',
                    ],
                ],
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
                options: [
                    'sourceUrl' => 'https://kartli.io/tarify/', 'directToCard' => true,
                    'renewalRub' => 0, 'renewalUsd' => 0,
                    'color' => '#b98b2e',
                    'sourceLabel' => 'Тарифы Kartli · 18.12.2026',
                    'dateLabel' => 'Курс из видео · допущение',
                    'notes' => [
                        'Курс для примера перенесён с базового тарифа.',
                    ],
                ],
            ),
        ];
    }

    /**
     * @param  Plan  $plan
     */
    protected function tariff(object $plan): array
    {
        $tariff = parent::tariff($plan);
        if ($plan->options['freeActiveFirstYear'] ?? false) {
            $tariff['rows']['Обслуживание'] = 'Первый год бесплатно, далее '.$this->charge($plan->fees['maintenance.after_first_year'] ?? null).'/мес.';
        }
        $tariff['rows']['Месяц без покупок'] = $this->charge($plan->fees['maintenance.inactive'] ?? $plan->fees['maintenance'] ?? null, zeroLabel: 'Бесплатно');
        $tariff['rows']['Оплата не в USD'] = $this->charge($plan->fees['conversion'] ?? null, zeroLabel: 'Без доплаты');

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
                .($fee && ! $fee->fee_bps && ! $fee->fixed_minor ? ', без отдельной комиссии' : ', '.$this->charge($fee)),
            'Срок действия' => $plan->validity_months ? $plan->validity_months.' месяцев' : 'Уточняется',
        ];
    }
}
