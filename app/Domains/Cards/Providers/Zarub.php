<?php

declare(strict_types=1);

namespace App\Domains\Cards\Providers;

use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
use App\Domains\Cards\Contracts\CardContract;
use App\Domains\Cards\Data\CardData;
use App\Domains\Cards\Data\CardUpdateData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * @phpstan-import-type Plan from CardContract
 *
 * @phpstan-type Restrictions array{
 *     cards: array<string,string>, blocked_countries: list<string>, conditional_countries: list<string>,
 *     blocked_mcc: list<array{code:string,name:string}>
 * }
 * @phpstan-type Terms array{
 *     issue: array{cents:int}, maintenance: array{cents:int}, first_topup: array{cents:int},
 *     purchase: array{cents:int}, transfer: array{bps:int},
 *     sbp: array{bps:int,minimum:int}, crypto: array{bps:int,minimum:int},
 *     rate: array{rub_ten_thousandths:int}, restrictions: Restrictions,
 *     virtual_rules?: array{cash_withdrawal:bool,in_store:bool}
 * }
 */
final class Zarub extends CardProvider
{
    private const string TARIFFS_URL = 'https://zarub.io/tariffs';

    public static function service(): array
    {
        return [
            'name' => 'Zarub',
            'url' => self::TARIFFS_URL,
            'profile' => [
                'description' => 'Виртуальная Visa для оплаты в интернете. Сначала пополняется счёт сервиса, затем деньги переводятся на карту.',
                'billing' => 'Публичного адреса для этой карты нет. Уточните реквизиты конкретной карты в кабинете или у поддержки Zarub.',
                'bank' => 'Карту выпускает банк-партнёр. Страна выпуска, название и адрес банка зависят от программы и требуют уточнения в Zarub.',
                'sources' => [
                    'Тарифы Zarub' => self::TARIFFS_URL,
                    'Оферта и банк-партнёр' => 'https://zarub.io/offer',
                ],
            ],
        ];
    }

    public static function sync(CardWriter $writer, array $service, CardUpdateData $update): void
    {
        $snapshot = $update->tariffs;
        if ($snapshot === null) {
            return;
        }

        /** @var Terms $terms */
        $terms = $snapshot['terms'];
        $date = $snapshot['checked_on'];
        $checked = (Carbon::createFromFormat('!d.m.Y', $date) ?? throw new UnexpectedValueException('Некорректная дата.'))->toDateString();
        $plan = $writer->ensurePlan($service, new CardData(
            slug: self::slug(),
            name: 'Виртуальная Visa',
            network: 'Visa',
            walletSupport: false,
            options: [
                'sourceDate' => $checked,
                'color' => '#2866e7',
                'fieldStepKop' => 100,
                'bankFeeStepKop' => 100,
                'notes' => [
                    'Сумму пополнения и комиссию СБП округляем вверх до рубля. Правило провайдера не подтверждено.',
                    'Срок действия карты не подтверждён. Выпуск оплачивается со счёта.',
                ],
            ],
        ));
        foreach (['issue', 'maintenance', 'purchase'] as $operation) {
            $writer->fee($plan->id, $plan->source_id, $operation, 'USD', $terms[$operation]['cents']);
        }
        $writer->fee($plan->id, $plan->source_id, 'transfer', 'USD', bps: $terms['transfer']['bps']);
        $writer->fee($plan->id, $plan->source_id, 'topup', 'RUB', bps: $terms['sbp']['bps'], minimum: $terms['sbp']['minimum']);
        $writer->fee($plan->id, $plan->source_id, 'topup', 'USD', bps: $terms['crypto']['bps'], condition: 'crypto', minimum: $terms['crypto']['minimum']);
        $writer->limit($plan->id, $plan->source_id, $checked, 'transfer', 'operation', 'USD', $terms['first_topup']['cents'], null);

        $writer->usdEstimate($plan->id, $plan->source_id, $checked, $terms['rate']['rub_ten_thousandths'], $checked);

        /** @var array{notes?:list<string>,...<string,mixed>} $options */
        $options = json_decode($plan->options, true, flags: JSON_THROW_ON_ERROR);
        $options = [
                'sourceDate' => $checked, 'dateLabel' => $date, 'sourceLabel' => 'Тарифы и калькулятор Zarub',
                'rateIsEstimated' => true, 'rateLabel' => 'примерный курс на ' . $date,
                'minTransferBasis' => 'net',
                'notes' => array_values(array_diff($options['notes'] ?? [], [
                    'Минимум первого перевода учитываем и при повторном пополнении. Это допущение.',
                ])),
            ] + $options;
        DB::table('card_providers')->where('id', $plan->provider_id)->update([
            'profile->card_restrictions' => $terms['restrictions'],
        ]);
        DB::table('card_plans')->where('id', $plan->id)->update([
            'checked_at' => $checked, 'options' => json_encode($options, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'rules' => json_encode($terms['virtual_rules'] ?? null, JSON_THROW_ON_ERROR),
        ]);
    }

    /** @param Plan $plan */
    protected function calculatorPlan(object $plan): array
    {
        $data = parent::calculatorPlan($plan);
        if ($plan->slug === 'zarub') {
            $data['estimatedTaxRegion'] = 'SG';
        }

        return $data;
    }

    public function page(): array
    {
        $page = parent::page();
        $page['virtual_rules'] = json_decode($this->plans[0]->rules ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        /** @var array<string,string> $sources */
        $sources = $page['sources'];
        $page['sources'] = $sources + [
                'Виртуальная карта Zarub' => 'https://zarub.io/virtualnaya-karta/',
                'Ограничения по странам и MCC' => self::TARIFFS_URL . '#card-restrictions',
            ];
        $options = $this->plans[0]->options;
        if (($options['rateIsEstimated'] ?? false) && is_string($options['dateLabel'] ?? null)) {
            $page['checked'] = 'Автопроверка · ' . $options['dateLabel'];
            $page['source_note'] = 'Цену выпуска, обслуживание, комиссии и курс проверяем по тарифам и калькулятору Zarub.';
            $page['rate_heading'] = 'Примерный курс';
            $page['rate_label'] = 'Калькулятор Zarub · ' . $options['dateLabel'];
            $page['rate_note'] = 'Курс при пополнении может отличаться. Комиссия СБП добавляется к сумме в рублях. Минимум пополнения карты считаем по сумме, которая поступит на карту после удержания комиссии за перевод.';
            $page['wallet_note'] = 'Для Apple Pay и Google Pay у Zarub есть отдельная карта.';
        }

        return $page;
    }

    /**
     * @param Plan $plan
     */
    protected function paymentDetails(object $plan): array
    {
        $topup = $plan->fees['topup'] ?? null;
        $crypto = $plan->fees['topup.crypto'] ?? null;
        $topupMinimum = $topup?->minimumAmount();
        $minimum = $plan->limits['transfer.operation']->minimum_minor ?? null;

        $details = [
            'Пополнение по СБП' => $this->charge($topup) . ($topupMinimum ? ', минимум ' . $this->number($topupMinimum) . ' ₽' : ''),
            'Зачисление на карту' => $this->charge($plan->fees['transfer'] ?? null),
            'Минимальное пополнение карты' => $minimum !== null ? $this->number($minimum / 100) . ' $' : 'Уточняется',
            'Регион для оценки налога' => 'Сингапур · по данным одной оплаты. Проверьте налог в счёте сервиса.',
        ];
        if ($crypto !== null) {
            $cryptoMinimum = $crypto->minimumAmount();
            $details['Пополнение в USDT, TRX или GRAM'] = 'от ' . $this->charge($crypto)
                . ($cryptoMinimum ? ', минимум ' . $this->number($cryptoMinimum) . ' $' : '');
        }

        return $details;
    }
}
