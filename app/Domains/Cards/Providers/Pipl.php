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
final class Pipl extends CardProvider
{
    protected const bool COMPARE_SUBSCRIPTIONS = false;

    public static function service(): array
    {
        return [
            'name' => 'Пипл',
            'url' => 'https://pipl.io/',
            'profile' => [
                'description' => 'Пример расчёта для универсальной Visa. Цена выпуска, комиссии и страна относятся к этому предложению и могут отличаться при новом заказе.',
                'checked' => 'Архивный пример · ноябрь 2026',
                'rate_label' => 'Пример · ноябрь 2026',
                'rate_note' => 'За 25 $ в примере заплатили 2 440 ₽. Курс уже включает расходы на пополнение и может измениться для другой суммы.',
                'wallet_note' => 'Поддержка кошельков зависит от выпуска. Проверьте назначение карты до заказа.',
                'billing' => 'Выберите карту в кабинете. Если в реквизитах указан платёжный адрес, используйте его вместе с индексом.',
                'bank' => 'Название и адрес эмитента для этого выпуска не подтверждены.',
                'sources' => [
                    'Условия карт Пипл' => 'https://help.pipl.io/article/nachalo-raboty/usloviya-kart/',
                    'Пополнение и адрес' => 'https://help.pipl.io/article/popolnenie-i-balans/voprosy-o-kartah-i-popolnenii/',
                ],
                'additional_details' => [
                    'Способы пополнения' => 'СБП и USDT. Проверьте доступные способы в разделе «Карты» → «Пополнить».',
                    'Комиссия за пополнение' => 'Включена в сумму примера. Отдельная ставка неизвестна.',
                ],
            ],
        ];
    }

    public static function sync(CardWriter $writer, array $service, ?Parser $parser): void
    {
        $writer->ensurePlan($service, new CardData(
            slug: 'pipl',
            name: 'Универсальная Visa',
            country: 'Сингапур',
            network: 'Visa',
            walletSupport: null,
            fees: new CardFeesData(
                issueRub: 1848,
                purchaseFeeUsd: 0.25,
                monthlyUsd: 5,
            ),
            funding: new CardFundingData(
                topupPercent: 0,
                transferPercent: 0,
                rate: 97.6,
                rateDate: '2026-11',
            ),
            options: [
                'color' => '#7852df',
                'sourceLabel' => 'Котировка $25 → 2 440 ₽',
                'notes' => [
                    'Эффективный курс рассчитан по примеру пополнения на 25 $. Для других сумм принято линейное масштабирование.',
                    'Для комиссии за покупку используется нижняя граница. Минимумы, срок действия и стоимость перевыпуска требуют подтверждения.',
                ],
                'dateLabel' => 'Материалы пользователя · ноябрь 2026',
            ],
        ));
    }

    /**
     * @param  Plan  $plan
     */
    protected function calculatorPlan(object $plan): array
    {
        return ['purchaseFrom' => true] + parent::calculatorPlan($plan);
    }

    /** @param Plan $plan */
    protected function tariff(object $plan): array
    {
        $tariff = parent::tariff($plan);
        if (isset($plan->fees['purchase'])) {
            $tariff['purchase'] = 'от '.$tariff['purchase'];
            $tariff['rows']['За покупку'] = $tariff['purchase'];
        }

        return $tariff;
    }
}
