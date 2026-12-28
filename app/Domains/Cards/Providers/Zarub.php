<?php

declare(strict_types=1);

namespace App\Domains\Cards\Providers;

use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
use App\Domains\Cards\Contracts\CardContract;
use App\Domains\Cards\Data\CardData;
use App\Domains\Cards\Data\CardFeesData;
use App\Domains\Cards\Data\CardFundingData;
use App\Domains\Cards\Data\CardOptionsData;
use App\Domains\Cards\Data\CardSourceData;
use App\Domains\Cards\Data\CardTopUpData;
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
 *     cards?:array<string,array{issue_cents:int,minimum_cents:int,maintenance_cents:?int,verification_required?:bool}>,
 *     issue?:array{cents:int}, maintenance?:array{cents:int}, first_topup?:array{cents:int},
 *     purchase: array{cents:int}, transfer: array{bps:int},
 *     sbp: array{bps:int,minimum:int}, crypto: array{bps:int,minimum:int},
 *     rate: array{rub_ten_thousandths:int}, restrictions: Restrictions,
 *     virtual_rules?: array{cash_withdrawal:bool,in_store:bool}
 * }
 */
final class Zarub extends CardProvider
{
    private const string TARIFFS_URL = 'https://zarub.io/tariffs';

    private const string DESCRIPTION = 'Сначала пополните счёт Zarub, затем переведите деньги на выбранную карту.';

    private const array CARDS = [
        'virtual' => 'Виртуальная Visa',
        'apple-pay' => 'Apple Pay / G Pay',
        'physical' => 'Физическая',
    ];

    public static function service(): array
    {
        return [
            'name' => 'Zarub',
            'url' => self::TARIFFS_URL,
            'profile' => [
                'description' => self::DESCRIPTION,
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
        $cards = $terms['cards'] ?? null;
        if ($cards === null && isset($terms['issue'], $terms['maintenance'], $terms['first_topup'])) {
            $cards = ['virtual' => [
                'issue_cents' => $terms['issue']['cents'],
                'maintenance_cents' => $terms['maintenance']['cents'],
                'minimum_cents' => $terms['first_topup']['cents'],
            ]];
        }
        if (! isset($cards['virtual'])) {
            throw new UnexpectedValueException('В данных Zarub нет условий виртуальной карты.');
        }

        $options = self::options($snapshot['source_url'], $date);
        foreach (self::CARDS as $id => $name) {
            if (! isset($cards[$id])) {
                continue;
            }

            $card = $cards[$id];
            $plan = $writer->ensurePlan($service, new CardData(
                slug: $id === 'virtual' ? self::slug() : self::slug().'-'.$id,
                name: $name,
                network: $id === 'virtual' ? 'Visa' : null,
                walletSupport: match ($id) {
                    'virtual' => false,
                    'apple-pay' => true,
                    default => null,
                },
                fees: new CardFeesData(
                    issueUsd: $card['issue_cents'] / 100,
                    purchaseFeeUsd: $terms['purchase']['cents'] / 100,
                    monthlyUsd: $card['maintenance_cents'] === null ? null : $card['maintenance_cents'] / 100,
                ),
                funding: new CardFundingData(
                    topupPercent: $terms['sbp']['bps'] / 100,
                    minBankFeeRub: $terms['sbp']['minimum'] / 100,
                    transferPercent: $terms['transfer']['bps'] / 100,
                    minTransferUsd: $card['minimum_cents'] / 100,
                ),
                options: $options,
            ), $checked, verificationRequired: $card['verification_required'] ?? null);
            $writer->fee($plan->id, $plan->source_id, 'topup', 'USD', bps: $terms['crypto']['bps'], condition: 'crypto', minimum: $terms['crypto']['minimum']);
            $writer->usdEstimate($plan->id, $plan->source_id, $checked, $terms['rate']['rub_ten_thousandths'], $checked);
            if ($id === 'virtual') {
                DB::table('card_plans')->where('id', $plan->id)->update([
                    'rules' => json_encode($terms['virtual_rules'] ?? null, JSON_THROW_ON_ERROR),
                ]);
            }
        }
        DB::table('card_providers')->where('id', $service['id'])->update([
            'profile->card_restrictions' => $terms['restrictions'],
        ]);
    }

    private static function options(string $sourceUrl, string $date): CardOptionsData
    {
        return new CardOptionsData(
            color: '#2866e7',
            source: new CardSourceData(
                sourceUrl: $sourceUrl,
                sourceLabel: 'Тарифы и калькулятор Zarub',
                dateLabel: $date,
                rateLabel: 'примерный курс на '.$date,
                rateIsEstimated: true,
            ),
            topUp: new CardTopUpData(
                fieldStepKop: 100,
                bankFeeStepKop: 100,
                minTransferBasis: 'net',
            ),
            notes: [
                'Сумму пополнения и комиссию СБП округляем вверх до рубля. Правило провайдера не подтверждено.',
                'Срок действия карты не подтверждён. Выпуск оплачивается со счёта.',
            ],
        );
    }

    /** @param Plan $plan */
    protected function calculatorPlan(object $plan): array
    {
        return ['estimatedTaxRegion' => 'SG', 'taxEstimateNote' => 'Регион определён по одной оплате. Сверьте налог со счётом.'] + parent::calculatorPlan($plan);
    }

    protected function verificationLabel(?bool $required): ?string
    {
        return match ($required) {
            true => 'Нужен паспорт или удостоверение личности · вход через Telegram',
            false => 'При выпуске обычно не нужна · вход через Telegram',
            null => null,
        };
    }

    protected function servicePage(): array
    {
        $page = parent::servicePage();
        $requirements = array_column($this->plans, 'verification_required', 'slug');
        if (in_array(false, $requirements, true)) {
            $page['verification_note'] = 'Для карт без обязательной верификации сервис может запросить документы дополнительно.';
            if (array_keys($requirements, true, true) === [self::slug().'-physical'] && ! in_array(null, $requirements, true)) {
                $page['verification_label'] = 'Нужна для физической карты · вход через Telegram';
            }
        }
        $page['description'] = self::DESCRIPTION;
        foreach ($this->plans as $plan) {
            if ($plan->slug !== self::slug()) {
                continue;
            }

            $page['virtual_rules'] = json_decode($plan->rules ?? 'null', true, flags: JSON_THROW_ON_ERROR);
            break;
        }
        /** @var array<string,string> $sources */
        $sources = $page['sources'];
        $page['sources'] = $sources + [
            'Виртуальная карта Zarub' => 'https://zarub.io/virtualnaya-karta/',
            'Оформление физической карты Zarub' => 'https://zarub.io/fizicheskaya-karta/',
            'Ограничения по странам и MCC' => self::TARIFFS_URL.'#card-restrictions',
        ];
        $options = $this->plans[0]->options->source;
        if ($options->rateIsEstimated && $options->dateLabel !== null) {
            $page['checked'] = 'Автопроверка · '.$options->dateLabel;
            $page['source_note'] = 'Цену выпуска, обслуживание, комиссии и курс проверяем по тарифам и калькулятору Zarub.';
            $page['rate_heading'] = 'Примерный курс';
            $page['rate_label'] = 'Калькулятор Zarub · '.$options->dateLabel;
            $page['rate_note'] = 'Курс при пополнении может отличаться. Комиссия СБП добавляется к сумме в рублях. Минимум пополнения карты считаем по сумме, которая поступит на карту после удержания комиссии за перевод.';
            $page['wallet_note'] = 'Для Apple Pay и Google Pay у Zarub есть отдельная карта.';
        }

        return $page;
    }

    /** @param Plan $plan */
    protected function tariff(object $plan): array
    {
        $tariff = parent::tariff($plan);
        $tariff['rows']['Верификация'] = $this->verificationLabel($plan->verification_required) ?? 'Уточняется';
        $minimum = $plan->limits['transfer.operation']->minimum_minor ?? null;
        $tariff['rows']['Минимальное пополнение карты'] = $minimum !== null ? $this->number($minimum / 100).' $' : 'Уточняется';
        if ($plan->slug === self::slug()) {
            $tariff['rows']['Регион для оценки налога'] = 'Сингапур · по данным одной оплаты. Проверьте налог в счёте сервиса.';
        }

        return $tariff;
    }

    /** @param Plan $plan */
    protected function paymentDetails(object $plan): array
    {
        $topup = $plan->fees['topup'] ?? null;
        $crypto = $plan->fees['topup.crypto'] ?? null;
        $topupMinimum = $topup?->minimumAmount();

        $details = [
            'Пополнение по СБП' => $this->charge($topup).($topupMinimum ? ', минимум '.$this->number($topupMinimum).' ₽' : ''),
            'Зачисление на карту' => $this->charge($plan->fees['transfer'] ?? null),
        ];
        if ($crypto !== null) {
            $cryptoMinimum = $crypto->minimumAmount();
            $details['Пополнение в USDT, TRX или GRAM'] = 'от '.$this->charge($crypto)
                .($cryptoMinimum ? ', минимум '.$this->number($cryptoMinimum).' $' : '');
        }

        return $details;
    }
}
