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
use App\Domains\Cards\Data\CardUpdateData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * @phpstan-import-type Plan from \App\Domains\Cards\Contracts\CardContract
 *
 * @phpstan-type Terms array{
 *     issue: array{rub_kop:int,usd_cents:int,usdt_hundredths:int,months:int,verification_required?:bool},
 *     fees: array{maintenance_cents:int,purchase_from_cents:int,decline_from_cents:int,topup_from_bps:int},
 *     limits: array{operation_cents:int,day_cents:int,lifetime_cents:int,first_deposit_cents:int,usdt_minimum_cents:int},
 *     rules: array{wallets:bool,restricted_countries:list<string>,minimum_cents?:int}
 * }
 */
final class Pipl extends CardProvider
{
    public const int USD_MARKUP_BPS = 2_000;

    protected const string EXAMPLE_RATE_LABEL = 'Пример · ноябрь 2026 · 2 440 ₽ за 25 $';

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

    public static function sync(CardWriter $writer, array $service, CardUpdateData $update): void
    {
        $snapshot = $update->tariffs;
        if ($snapshot === null) {
            self::manualPlan($writer, $service);

            return;
        }

        /** @var Terms $terms */
        $terms = $snapshot['terms'];
        $date = $snapshot['checked_on'];
        $checked = (Carbon::createFromFormat('!d.m.Y', $date) ?? throw new UnexpectedValueException('Некорректная дата.'))->toDateString();
        $limits = $terms['limits'];
        $fees = $terms['fees'];
        $plan = $writer->ensurePlan($service, new CardData(
            slug: self::slug(),
            name: 'Универсальная Visa',
            country: 'Сингапур',
            network: 'Visa',
            walletSupport: $terms['rules']['wallets'],
            lifeMonths: $terms['issue']['months'],
            fees: new CardFeesData(
                issueRub: $terms['issue']['rub_kop'] / 100,
                purchaseFeeUsd: $fees['purchase_from_cents'] / 100,
                monthlyUsd: $fees['maintenance_cents'] / 100,
            ),
            funding: new CardFundingData(
                topupPercent: 0,
                transferPercent: 0,
                rate: 97.6,
                rateDate: '2026-11',
                minTransferUsd: isset($terms['rules']['minimum_cents']) ? $terms['rules']['minimum_cents'] / 100 : null,
            ),
            options: new CardOptionsData(
                color: '#7852df',
                source: new CardSourceData(
                    sourceUrl: $snapshot['source_url'],
                    referenceUrl: $snapshot['reference_url'],
                    termsCheckedOn: $date,
                    sourceLabel: 'Пипл · универсальная Visa',
                    dateLabel: 'Условия на '.$date,
                    rateIsEstimated: true,
                ),
            ),
        ), checkedOn: $checked, verificationRequired: $terms['issue']['verification_required'] ?? null);
        $writer->fee($plan->id, $plan->source_id, 'decline', 'USD', $fees['decline_from_cents']);
        $writer->fee($plan->id, $plan->source_id, 'topup', 'RUB', bps: $fees['topup_from_bps'], condition: 'published_minimum');
        foreach (['operation', 'day'] as $period) {
            $writer->limit($plan->id, $plan->source_id, $checked, 'purchase', $period, 'USD', null, $limits[$period.'_cents']);
        }
        $writer->limit($plan->id, $plan->source_id, $checked, 'topup_usdt', 'operation', 'USD', $limits['usdt_minimum_cents'], null);
        $writer->limit($plan->id, $plan->source_id, $checked, 'first_deposit', 'operation', 'USD', $limits['first_deposit_cents'], null);
        DB::table('card_plans')->where('id', $plan->id)->update([
            'rules' => json_encode(['restricted_countries' => $terms['rules']['restricted_countries']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'details' => json_encode([
                'lifetime_cents' => $limits['lifetime_cents'],
                'usd_cents' => $terms['issue']['usd_cents'],
                'usdt_hundredths' => $terms['issue']['usdt_hundredths'],
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    /** @param array{id:int,name:string,url:string} $service */
    private static function manualPlan(CardWriter $writer, array $service): void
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
            options: new CardOptionsData(
                color: '#7852df',
                source: new CardSourceData(
                    sourceLabel: 'Котировка $25 → 2 440 ₽',
                    dateLabel: 'Материалы пользователя · ноябрь 2026',
                ),
            ),
        ));
    }

    protected function verificationLabel(?bool $required): ?string
    {
        return $required === true ? 'Обязательна · через «Нейровижн»' : parent::verificationLabel($required);
    }

    protected function servicePage(): array
    {
        /** @var array{sources:array<string,string>,details:array<string,string>,...<string,mixed>} $page */
        $page = parent::servicePage();
        if ($this->plans[0]->verification_required) {
            $page['verification_note'] = 'Начните проверку в личном кабинете Пипла. По опыту пользователя, проверка проходит на kyc.neuro-vision.ru.';
            $page['sources']['Нейровижн · проверка личности'] = 'https://kyc.neuro-vision.ru/';
        }
        $page['sources']['Как проверить сумму пополнения'] = 'https://help.pipl.io/article/popolnenie-i-balans/popolnenie-balansa/';
        $plan = $this->plans[0];
        $page['rate_note'] = $this->isExampleRate($plan)
            ? 'В примере 2 440 ₽ за 25 $ уже включают расходы на пополнение. Чтобы узнать свой курс, откройте «MasterCard/VISA» → «Пополнить» и разделите итог в рублях на сумму зачисления в долларах.'
            : 'Курс уже включает комиссию за пополнение. Точный итог проверьте в разделе «MasterCard/VISA» → «Пополнить».';
        if ($plan->options->source->termsCheckedOn === null) {
            if ($plan->quote?->kind === 'estimate') {
                $page['details']['Комиссия за пополнение'] = 'Учтена в примерном курсе';
            }

            return $page;
        }

        $page['description'] = 'Виртуальная Visa в долларах США. Для выпуска используем цену в рублях из формы заказа универсальной карты.';
        $page['source_note'] = 'Проверяем форму выпуска, комиссии виртуальных карт и ограничения для универсальной Visa. Точная стоимость зависит от способа оплаты.';
        $sources = ['Тарифы и выпуск' => $plan->source_url];
        if ($plan->options->source->referenceUrl !== null) {
            $sources['Условия Visa'] = $plan->options->source->referenceUrl;
        }
        $page['sources'] = $sources + $page['sources'];
        $page['details'] = $this->publishedDetails($plan) + $this->depositDetails($plan) + $page['details'];

        return $page;
    }

    /**
     * @param  Plan  $plan
     * @return array<string,string>
     */
    private function publishedDetails(object $plan): array
    {
        /** @var array{lifetime_cents?:int,usd_cents?:int,usdt_hundredths?:int} $details */
        $details = json_decode($plan->details ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        /** @var array{restricted_countries?:list<string>} $rules */
        $rules = json_decode($plan->rules ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $minimumFee = $plan->fees['topup.published_minimum'] ?? null;
        $countries = $rules['restricted_countries'] ?? [];

        return array_filter([
            'Выпуск по тарифу' => $this->amount($details['usd_cents'] ?? null),
            'Срок действия по справке Пипл' => $plan->validity_months ? $plan->validity_months.' мес.' : null,
            'Выпуск за криптовалюту' => $this->amount($details['usdt_hundredths'] ?? null, currency: 'USDT'),
            'Первое пополнение при выпуске' => $this->amount($plan->limits['first_deposit.operation']->minimum_minor ?? null, 'от '),
            'Повторное пополнение через USDT' => $this->amount($plan->limits['topup_usdt.operation']->minimum_minor ?? null, 'от '),
            'Комиссия за пополнение' => $minimumFee ? 'от '.$this->charge($minimumFee).' в зависимости от способа. Учтена в курсе' : null,
            'За весь срок действия' => $this->amount($details['lifetime_cents'] ?? null, 'до '),
            'Страны с ограничениями' => implode(', ', $countries),
        ]);
    }

    private function amount(?int $minor, string $prefix = '', string $currency = '$'): ?string
    {
        return $minor === null ? null : $prefix.$this->number($minor / 100).' '.$currency;
    }

    /**
     * @param  Plan  $plan
     * @return array<string,string>
     */
    private function depositDetails(object $plan): array
    {
        $details = [];
        $minimum = $plan->limits['transfer.operation']->minimum_minor ?? null;
        if ($minimum !== null) {
            $details['Повторное пополнение по справке Visa'] = 'от '.$this->number($minimum / 100).' $';
        }
        $warning = $this->minimumWarning($plan);
        if ($warning !== null) {
            $details['Разные минимумы'] = $warning;
        }

        return $details;
    }

    /** @param Plan $plan */
    private function minimumWarning(object $plan): ?string
    {
        $minimum = $plan->limits['first_deposit.operation']->minimum_minor ?? null;
        $reference = $plan->limits['transfer.operation']->minimum_minor ?? null;
        if ($minimum === null || $reference === null || $reference === $minimum) {
            return null;
        }

        return 'В справке указано '.$this->number($reference / 100).' $, в форме выпуска — '.$this->number($minimum / 100).' $. Первое пополнение считаем по форме выпуска.';
    }

    /** @param Plan $plan */
    protected function calculatorPlan(object $plan): array
    {
        $data = parent::calculatorPlan($plan);
        if (! $this->isExampleRate($plan)) {
            $data['sourceLabel'] = 'Пипл · универсальная Visa';
        }
        $data['notes'] = [
            'Комиссия за пополнение уже включена в курс.',
            $plan->options->source->termsCheckedOn === null
                ? 'Для комиссии за покупку используется нижняя граница. Минимумы, срок действия и стоимость перевыпуска требуют подтверждения.'
                : 'За покупку учтена минимальная комиссия. Точную сумму проверьте перед оплатой.',
        ];
        $minimum = $plan->limits['first_deposit.operation']->minimum_minor ?? null;
        if ($minimum !== null) {
            $data['firstDepositUsd'] = $minimum / 100;
        }
        if (isset($plan->fees['topup.published_minimum'])) {
            $data['topupFromPercent'] = $plan->fees['topup.published_minimum']->percent();
        }

        $warning = $this->minimumWarning($plan);
        if ($warning !== null) {
            $data['notes'][] = $warning;
        }

        $available = $plan->options->source->termsCheckedOn !== null && isset($data['firstDepositUsd'], $data['topupFromPercent']);

        return ['purchaseFrom' => true, 'availableForCalculator' => $available] + $data;
    }

    /** @param Plan $plan */
    protected function tariff(object $plan): array
    {
        $tariff = parent::tariff($plan);
        if (isset($plan->fees['purchase'])) {
            $tariff['purchase'] = 'от '.$tariff['purchase'];
            $tariff['rows']['За покупку'] = $tariff['purchase'];
        }

        if (isset($plan->fees['decline'])) {
            $tariff['rows']['Отклонённая операция'] = 'от '.$this->charge($plan->fees['decline']);
        }

        return $tariff;
    }
}
