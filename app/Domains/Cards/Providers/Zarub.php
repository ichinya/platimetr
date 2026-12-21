<?php

declare(strict_types=1);

namespace App\Domains\Cards\Providers;

use App\Domains\Cards\CardProvider;

/** @phpstan-import-type Plan from \App\Domains\Cards\CardContract */
final class Zarub extends CardProvider
{
    public static function initialData(): array
    {
        return [
            'name' => 'Zarub',
            'profile' => [
                'description' => 'Виртуальная Visa для оплаты в интернете. Сначала пополняется счёт сервиса, затем деньги переводятся на карту.',
                'checked' => 'Вручную · 19.12.2026',
                'rate_label' => 'Пример · 25.11.2026',
                'rate_note' => 'Курс из примера пополнения. Перед оплатой проверьте итог в рублях и сколько долларов поступит на карту.',
                'wallet_note' => 'У Zarub есть отдельная карта для Apple Pay и Google Pay. Её выпуск стоит 30 $, в расчёте выбрана обычная виртуальная Visa.',
                'billing' => 'Публичного адреса для этой карты нет. Уточните реквизиты конкретной карты в кабинете или у поддержки Zarub.',
                'bank' => 'Карту выпускает банк-партнёр. Страна выпуска, название и адрес банка зависят от программы и требуют уточнения в Zarub.',
                'sources' => [
                    'Тарифы Zarub' => 'https://zarub.io/tariffs',
                    'Оферта и банк-партнёр' => 'https://zarub.io/offer',
                ],
                'additional_details' => [
                    'Пополнение в USDT, TRX или GRAM' => 'от 3%, минимум 1 $',
                ],
            ],
            'plans' => [
                [
                    'id' => 'zarub',
                    'plan' => 'Виртуальная Visa',
                    'color' => '#2866e7',
                    'issueUsd' => 19,
                    'purchaseFeeUsd' => 0.35,
                    'rate' => 101.94,
                    'topupPercent' => 7,
                    'minBankFeeRub' => 1,
                    'transferPercent' => 1.5,
                    'minTransferUsd' => 10,
                    'minFundingRub' => 100,
                    'minTransferBasis' => 'gross-assumed',
                    'fieldStepKop' => 100,
                    'bankFeeStepKop' => 100,
                    'walletSupport' => false,
                    'sourceDate' => '2026-11-25',
                    'dateLabel' => '25.11.2026 · пополнение',
                    'sourceUrl' => 'https://zarub.io/tariffs',
                    'sourceLabel' => 'Пополнение и тарифы ZARUB · 18.12.2026',
                    'notes' => [
                        'Сумму пополнения и комиссию СБП округляем вверх до рубля. Правило провайдера не подтверждено.',
                        'Минимум первого перевода учитываем и при повторном пополнении. Это допущение.',
                        'Срок действия карты не подтверждён. Выпуск оплачивается со счёта.',
                    ],
                    'rateDate' => '2026-11-25',
                    'network' => 'Visa',
                    'monthlyUsd' => 0,
                ],
            ],
        ];
    }

    /**
     * @param  Plan  $plan
     */
    protected function paymentDetails(object $plan): array
    {
        $topup = $plan->fees['topup'] ?? null;
        $minimum = $plan->limits['transfer.operation']->minimum_minor ?? null;

        return [
            'Пополнение по СБП' => $this->charge($topup).($topup?->minimum_fee_minor ? ', минимум '.$this->number($topup->minimum_fee_minor / 100).' ₽' : ''),
            'Зачисление на карту' => $this->charge($plan->fees['transfer'] ?? null),
            'Первое пополнение карты' => $minimum ? 'от '.$this->number($minimum / 100).' $' : 'Уточняется',
        ];
    }
}
