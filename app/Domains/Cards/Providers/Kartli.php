<?php

declare(strict_types=1);

namespace App\Domains\Cards\Providers;

use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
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

    /** @return non-empty-list<array{id:string,plan:string,sourceUrl:string,...<string,mixed>}> */
    private static function plans(): array
    {
        $common = [
            'minFundingRub' => 1500,
            'directToCard' => true,
            'rate' => 95.75,
            'lifeMonths' => 36,
            'country' => 'Сингапур',
            'rateDate' => '2026-10',
            'network' => 'Visa',
            'topupPercent' => 0,
            'transferPercent' => 0,
        ];

        return [
            [
                ...$common,
                'id' => 'kartli-basic',
                'conversionFeeUsd' => 0.5,
                'conversionBps' => 110,
                'monthlyLimitUsd' => 10_000,
                'plan' => 'Для подписок',
                'color' => '#4165ad',
                'issueRub' => 990,
                'monthlyUsd' => 1,
                'inactiveMonthlyUsd' => 2,
                'purchaseFeeUsd' => 0.25,
                'walletSupport' => false,
                'freeIssueCalendarMonth' => true,
                'sourceUrl' => 'https://kartli.io/legal/rules/',
                'sourceLabel' => 'Правила Kartli · 18.12.2026',
                'dateLabel' => 'Курс из видео · октябрь 2026',
                'notes' => [
                    'Курс взят из исторического примера пополнения.',
                ],
            ],
            [
                ...$common,
                'id' => 'kartli-travel',
                'conversionFeeUsd' => 0.5,
                'conversionBps' => 110,
                'monthlyLimitUsd' => 50_000,
                'renewalRub' => 0,
                'renewalUsd' => 0,
                'plan' => 'Для путешествий',
                'color' => '#303845',
                'issueRub' => 2990,
                'monthlyUsd' => 0,
                'afterFirstYearMonthlyUsd' => 1,
                'inactiveMonthlyUsd' => 1,
                'purchaseFeeUsd' => 0.25,
                'walletSupport' => true,
                'freeActiveFirstYear' => true,
                'sourceUrl' => 'https://kartli.io/tarify/',
                'sourceLabel' => 'Тарифы Kartli · 18.12.2026',
                'dateLabel' => 'Курс из видео · допущение',
                'notes' => [
                    'Курс для примера перенесён с базового тарифа.',
                    'В расчёте для существующей карты принят возраст менее года.',
                ],
            ],
            [
                ...$common,
                'id' => 'kartli-premium',
                'monthlyLimitUsd' => 200_000,
                'renewalRub' => 0,
                'renewalUsd' => 0,
                'plan' => 'Premium',
                'color' => '#b98b2e',
                'issueRub' => 9990,
                'walletSupport' => true,
                'sourceUrl' => 'https://kartli.io/tarify/',
                'sourceLabel' => 'Тарифы Kartli · 18.12.2026',
                'dateLabel' => 'Курс из видео · допущение',
                'notes' => [
                    'Курс для примера перенесён с базового тарифа.',
                ],
                'monthlyUsd' => 0,
                'purchaseFeeUsd' => 0,
            ],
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
        $tariff['rows']['Месяц без покупок'] = isset($plan->fees['maintenance.inactive'])
            ? $this->charge($plan->fees['maintenance.inactive'], true) : 'Бесплатно';
        $tariff['rows']['Оплата не в USD'] = isset($plan->fees['conversion'])
            ? $this->charge($plan->fees['conversion'], true) : 'Без доплаты';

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
