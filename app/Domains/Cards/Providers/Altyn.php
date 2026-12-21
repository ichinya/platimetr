<?php

declare(strict_types=1);

namespace App\Domains\Cards\Providers;

use App\Domains\Cards\AltynImport;
use App\Domains\Cards\AltynPage;
use App\Domains\Cards\AltynSnapshot;
use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
use App\Parsers\Cards\AltynCardRules;
use App\Parsers\Cards\AltynCardSnapshot;
use App\Parsers\Cards\AltynCardTerms;
use App\Parsers\Contracts\Parser;
use App\Parsers\Rates\CbrUsdRate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Plan from \App\Domains\Cards\CardContract
 *
 * @phpstan-type Terms array{
 *     card:array{country:string,currency:string,issuer?:string,nfc?:bool,billing_path?:string,confirmation?:string,...},
 *     issue:array{kopecks:int},maintenance:array{kopecks:int},purchase:array{bps:int},
 *     topup:array{bps:int,methods?:list<string>,own_accounts_only?:bool},withdrawal:array{bps:int},transfer:array{bps:int},
 *     stablecoin_withdrawal:array{bps:int,...},wallet_bank?:array{name:string,country:string,license:string},
 *     third_currency:array{min_bps:int,max_bps:int,average_min_bps:int,average_max_bps:int},
 *     limits:array{per_payment_usd:int,per_day_usd:?int,per_month_usd?:?int},
 *     article_limits?:array{verified:bool,agree?:bool,per_payment_usd?:int,per_day_usd?:?int},
 *     comparison?:array{domains_agree:bool,...},...<string,mixed>
 * }
 */
final class Altyn extends CardProvider
{
    public static function initialData(): array
    {
        return [
            'name' => 'Алтын',
            'profile' => [
                'description' => 'Долларовая карта для подписок и покупок за границей. Деньги хранятся в рублях и конвертируются в момент оплаты.',
                'wallet_note' => 'При добавлении карты в Apple Wallet или Google Wallet введите реквизиты вручную и скопируйте адрес из кошелька.',
                'bank' => 'Эмитент карты USD и адрес его офиса в условиях не названы.',
                'gosuslugi_consent' => [
                    'observed' => 'ноябрь 2026',
                    'requester' => 'ООО Банк «Пэйджин»',
                    'processor' => 'ООО РНКО «Платежный конструктор»',
                    'purpose' => 'Выпуск и обслуживание банковской карты, кроме кредитной.',
                ],
                'sources' => [
                    'Карта · altyn.one' => 'https://altyn.one/card/',
                    'Комиссии · altyn.one' => 'https://altyn.one/faq/',
                    'Карта · altyn.in' => 'https://altyn.in/card/',
                    'Комиссии · altyn.in' => 'https://altyn.in/faq/',
                    'Правила сервиса' => 'https://altyn.one/service-rules.html',
                    'Банк кошелька' => 'https://altyn.one/user-agreement.html',
                    'Банк «Пэйджин» в реестре ЦБ' => 'https://www.cbr.ru/finorg/foinfo/?ogrn=1227800048068',
                    'Смена названия банка (PDF)' => 'https://paymentkit.ru/doc/Usloviya_osuschestvleniya_perevoda_denejnyh_sredstv_s_ispolzovaniem_Internet-resursa.pdf#page=2',
                    'Apple Wallet' => 'https://altyn.one/blog/apple-wallet-karta-altyn/',
                    'Google Wallet' => 'https://altyn.one/blog/google-wallet-karta-altyn/',
                    'Сравнение лимитов карт' => 'https://altyn.one/blog/plastikovaya-dollarovaya-karta-altyn/',
                ],
            ],
            'plans' => [
                [
                    'id' => 'altyn',
                    'plan' => 'Виртуальная USD',
                    'country' => 'Сингапур',
                    'color' => '#e4b323',
                    'network' => null,
                    'promoIssueRub' => 2093,
                    'promoCode' => 'MILLIARDOM',
                    'walletSupport' => true,
                    'sourceDate' => '2026-12-03',
                    'dateLabel' => '03.12.2026 · личный кабинет',
                    'sourceUrl' => 'https://altyn.one/card/',
                    'sourceLabel' => 'Скриншот кабинета',
                    'notes' => [
                        'Курс 85,91 ₽/$ из предоставленного скриншота 03.12.2026; это не текущая котировка.',
                        'Базовый выпуск 2 990 ₽. Оплата 2 093 ₽ с промокодом MILLIARDOM подтверждена пользователем 03.12.2026; доступность скидки для нового заказа не подтверждена.',
                        'Поддержка Apple Pay / Google Pay указана в кабинете карты; приём у конкретного продавца не гарантируется.',
                        'Баланс в рублях. Конвертация в момент оплаты по курсу кабинета. Для третьей валюты возможны ещё 1–3%.',
                        'Минимумы, срок действия и будущая стоимость перевыпуска не подтверждены.',
                    ],
                ],
            ],
        ];
    }

    public static function sync(CardWriter $writer, ?Parser $parser): void
    {
        /** @var object{id:int,provider_id:int,source_id:int}|null $plan */
        $plan = DB::table('card_plans as c')->join('card_providers as p', 'p.id', '=', 'c.provider_id')
            ->where('p.slug', self::slug())->where('c.slug', 'altyn')->first(['c.*']);
        if (! $plan) {
            return;
        }

        $snapshots = app(AltynCardSnapshot::class);
        if ($parser === null || $parser instanceof AltynCardTerms) {
            AltynImport::syncTerms($plan, $writer, $snapshots);
        }
        if ($parser === null || $parser instanceof AltynCardRules) {
            $rules = $snapshots->rules();
            if ($rules !== null) {
                DB::table('card_plans')->where('id', $plan->id)->update(['rules' => json_encode($rules, JSON_THROW_ON_ERROR)]);
            }
        }
        if ($parser === null || $parser instanceof CbrUsdRate) {
            $estimate = $snapshots->rateEstimate();
            if ($estimate !== null) {
                $writer->usdEstimate($plan->id, $estimate['effective_on'], $estimate['kopecks']);
            }
        }
    }

    /** @return array{checked_on:string,terms:array<string,mixed>}|null */
    public function snapshot(): ?array
    {
        return AltynSnapshot::read($this->plans[0], $this->provider);
    }

    /** @return array{checked_on:string,terms:array<string,mixed>}|null */
    public function rules(): ?array
    {
        /** @var array{checked_on:string,terms:array<string,mixed>}|null */
        return json_decode($this->plans[0]->rules ?? 'null', true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array{effective_on:string,rub_ten_thousandths:int}|null  $official
     * @return array{effective_on:string,kopecks:int,cbr_units:?int,url:string}|null
     */
    public function estimate(?array $official = null): ?array
    {
        $plan = $this->plans[0];
        if (! $plan->quote) {
            return null;
        }
        $date = Carbon::parse($plan->quote->effective_at)->format('d.m.Y');

        return [
            'effective_on' => $date, 'kopecks' => (int) round($this->rate($plan) * 100),
            'cbr_units' => match ($official['effective_on'] ?? null) {
                $date => $official['rub_ten_thousandths'], default => null
            },
            'url' => 'https://www.cbr.ru/currency_base/daily/?UniDbQuery.Posted=True&UniDbQuery.To='.$date,
        ];
    }

    public function calculatorData(array $rates): array
    {
        return parent::calculatorData($rates) + [
            'altynCard' => $this->snapshot(),
            'altynRate' => $this->estimate($rates['USD'] ?? null),
            'altynRules' => $this->rules(),
        ];
    }

    /**
     * @param  Plan  $plan
     */
    protected function calculatorPlan(object $plan): array
    {
        $data = parent::calculatorPlan($plan);
        $data['notes'] = [];
        $data['monthlyUsd'] = 0;
        $data['transferPercent'] = 0;

        return $data;
    }

    /**
     * @param  Plan  $plan
     */
    protected function tariff(object $plan): array
    {
        $tariff = parent::tariff($plan);
        if ($plan->details === null) {
            $tariff['wallet'] = null;
            $tariff['rows']['Apple Pay и Google Pay'] = 'Уточняется';
        }
        if (isset($plan->fees['purchase'])) {
            $tariff['purchase'] = $this->number($plan->fees['purchase']->fee_bps / 100).'%';
            $tariff['rows']['За покупку'] = $tariff['purchase'];
        }

        return $tariff;
    }

    public function page(): array
    {
        /** @var array{sources:array<string,string>,bank:string,...<string,mixed>} $service */
        $service = parent::page();
        $service['rules'] = $this->rules();

        return AltynPage::build($service, $this->snapshot(), $this->estimate());
    }
}
