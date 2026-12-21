<?php

declare(strict_types=1);

namespace App\Domains\Cards\Providers;

use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
use App\Parsers\Cards\AltynCardRules;
use App\Parsers\Cards\AltynCardSnapshot;
use App\Parsers\Cards\AltynCardTerms;
use App\Parsers\Contracts\Parser;
use App\Parsers\Rates\CbrUsdRate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class Altyn extends CardProvider
{
    private const array LIMITS = ['per_payment_usd' => 'operation', 'per_day_usd' => 'day', 'per_month_usd' => 'month'];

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
        $plan = DB::table('card_plans as c')->join('card_providers as p', 'p.id', '=', 'c.provider_id')
            ->where('p.slug', self::slug())->where('c.slug', 'altyn')->first(['c.*']);
        if (! $plan) {
            return;
        }

        $snapshots = app(AltynCardSnapshot::class);
        if ($parser === null || $parser instanceof AltynCardTerms) {
            self::syncTerms($plan, $writer, $snapshots);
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

    private static function syncTerms(object $plan, CardWriter $writer, AltynCardSnapshot $snapshots): void
    {
        $snapshot = $snapshots->latest();
        if (! $snapshot) {
            return;
        }

        $terms = $snapshot['terms'];
        $checked = Carbon::createFromFormat('!d.m.Y', $snapshot['checked_on'])->toDateString();
        DB::table('card_providers')->where('id', $plan->provider_id)->update([
            'wallet_operator' => $terms['wallet_bank']['name'] ?? null,
            'wallet_country' => $terms['wallet_bank']['country'] ?? null,
            'verification_details' => isset($terms['verification']) ? json_encode($terms['verification'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
        ]);

        foreach (['issue', 'maintenance'] as $operation) {
            $writer->fee($plan->id, $plan->source_id, $operation, 'RUB', $terms[$operation]['kopecks']);
            unset($terms[$operation]);
        }
        foreach (['purchase', 'topup', 'withdrawal', 'transfer', 'stablecoin_withdrawal'] as $operation) {
            $writer->fee($plan->id, $plan->source_id, $operation, 'RUB', bps: $terms[$operation]['bps']);
            unset($terms[$operation]['bps']);
        }
        foreach (self::LIMITS as $field => $period) {
            if (array_key_exists($field, $terms['limits'])) {
                $max = $terms['limits'][$field];
                $writer->limit($plan->id, $plan->source_id, $checked, 'purchase', $period, 'USD', null, $max === null ? null : $max * 100);
            } else {
                DB::table('card_limits')->where(['card_plan_id' => $plan->id, 'operation' => 'purchase', 'period' => $period, 'currency' => 'USD', 'method' => '*'])->delete();
            }
        }

        $card = $terms['card'];
        unset($terms['limits'], $terms['verification'], $terms['wallet_bank']['name'], $terms['wallet_bank']['country'],
            $terms['card']['issuer'], $terms['card']['currency'], $terms['card']['country'], $terms['card']['nfc']);
        DB::table('card_plans')->where('id', $plan->id)->update([
            'issuer' => $card['issuer'] ?? null, 'issuer_country' => $card['country'], 'billing_country' => $card['country'],
            'currency' => $card['currency'], 'apple_pay' => $card['nfc'] ?? null, 'google_pay' => $card['nfc'] ?? null,
            'checked_at' => $checked, 'details' => json_encode($terms, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** @return array{checked_on:string,terms:array<string,mixed>}|null */
    public function snapshot(): ?array
    {
        $plan = $this->plans[0];
        if ($plan->details === null) {
            return null;
        }
        $terms = json_decode($plan->details, true, flags: JSON_THROW_ON_ERROR);
        foreach (['issue', 'maintenance'] as $operation) {
            if (! isset($plan->fees[$operation])) {
                return null;
            }
            $terms[$operation]['kopecks'] = $plan->fees[$operation]->fixed_minor;
        }
        foreach (['purchase', 'topup', 'withdrawal', 'transfer', 'stablecoin_withdrawal'] as $operation) {
            if (! isset($plan->fees[$operation])) {
                return null;
            }
            $terms[$operation]['bps'] = $plan->fees[$operation]->fee_bps;
        }
        foreach (self::LIMITS as $field => $period) {
            $limit = $plan->limits['purchase.'.$period] ?? null;
            if ($limit) {
                $terms['limits'][$field] = $limit->unlimited ? null : intdiv($limit->maximum_minor, 100);
            }
        }
        if (! isset($terms['limits']['per_payment_usd']) || ! array_key_exists('per_day_usd', $terms['limits'])) {
            return null;
        }
        $terms['card'] += array_filter([
            'country' => $plan->issuer_country, 'currency' => $plan->currency, 'issuer' => $plan->issuer,
            'nfc' => $plan->apple_pay && $plan->google_pay ? true : null,
        ], static fn (mixed $value): bool => $value !== null);
        if ($this->provider->verification_details !== null) {
            $terms['verification'] = json_decode($this->provider->verification_details, true, flags: JSON_THROW_ON_ERROR);
        }
        if ($this->provider->wallet_operator !== null) {
            $terms['wallet_bank']['name'] = $this->provider->wallet_operator;
            $terms['wallet_bank']['country'] = $this->provider->wallet_country;
        }

        return ['checked_on' => Carbon::parse($plan->checked_at)->format('d.m.Y'), 'terms' => $terms];
    }

    /** @return array{checked_on:string,terms:array<string,mixed>}|null */
    public function rules(): ?array
    {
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
            'cbr_units' => ($official['effective_on'] ?? null) === $date ? $official['rub_ten_thousandths'] : null,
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

    protected function calculatorPlan(object $plan): array
    {
        $data = parent::calculatorPlan($plan);
        $data['notes'] = [];
        $data['monthlyUsd'] = 0;
        $data['transferPercent'] = 0;

        return $data;
    }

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
        $service = parent::page();
        $snapshot = $this->snapshot();
        $terms = $snapshot['terms'] ?? null;
        $estimate = $this->estimate();
        $service['rules'] = $this->rules();
        $service['compared'] = $terms['comparison']['domains_agree'] ?? false;
        $service['checked'] = $snapshot ? 'Автопроверка · '.$snapshot['checked_on'] : 'Условия ещё не загружены';
        $service['rate'] = $estimate ? '≈ '.number_format($estimate['kopecks'] / 100, 2, ',', ' ').' ₽/$' : 'Нет данных';
        $service['rate_label'] = $estimate['effective_on'] ?? 'Курс ещё не загружен';
        $service['rate_note'] = 'Фактический курс оплаты смотрите в кошельке в разделе «Тарифы и лимиты».';
        if ($estimate) {
            $service['rate_heading'] = 'Примерный курс';
            $service['sources']['Курс Банка России'] = $estimate['url'];
        }

        $service['country'] = $terms['card']['country'] ?? 'Не указана';
        $service['bank'] = $terms['card']['issuer'] ?? $service['bank'];
        $service['verification'] = $terms['verification'] ?? [];
        $service['rub_card'] = $terms['rub_card'] ?? null;
        $service['billing'] = isset($terms['card']['billing_path'])
            ? 'В кошельке откройте '.$terms['card']['billing_path'].'. Скопируйте оттуда адрес, страну и индекс.'
            : 'Уточните реквизиты в кошельке.';
        if (! $terms) {
            return $service;
        }
        $bank = $terms['wallet_bank'] ?? null;
        if ($bank) {
            $service['wallet_bank'] = 'КБ «'.$bank['name'].'», '.$bank['country'].', лицензия №'.$bank['license'].'.';
            if ($bank['name'] === 'Черноморский банк развития' && $bank['license'] === '011') {
                $service['wallet_bank'] .= ' Город Сухум, ул. Лакоба, 35.';
                $service['sources']['Реквизиты банка'] = 'https://www.bsdbank.com/ru/rekvizity';
            }
        }
        $fx = $terms['third_currency'];
        $topup = $terms['topup'];
        $service['details'] = [
            'Способы пополнения' => isset($topup['methods']) ? implode(' · ', $topup['methods']) : 'Уточните в кошельке',
            'Пополнение кошелька' => $this->number($topup['bps'] / 100).'%'.(($topup['own_accounts_only'] ?? false) ? '. Банковские переводы только со своих счетов.' : ''),
            'Вывод себе' => $this->number($terms['withdrawal']['bps'] / 100).'%',
            'Перевод другому человеку' => $this->number($terms['transfer']['bps'] / 100).'%',
            'Вывод в стейблкоинах' => $this->number($terms['stablecoin_withdrawal']['bps'] / 100).'% + комиссия сети',
            'Оплата в третьей валюте' => $this->number($fx['min_bps'] / 100).'–'.$this->number($fx['max_bps'] / 100).'%, в среднем '.$this->number($fx['average_min_bps'] / 100).'–'.$this->number($fx['average_max_bps'] / 100).'%',
        ];
        $service['confirmation'] = $terms['card']['confirmation'] ?? null;
        $service['limits'] = $this->limits($terms['limits']);
        if (($terms['article_limits']['verified'] ?? false) && ! ($terms['article_limits']['agree'] ?? false)) {
            $service['article_limit'] = $this->limits($terms['article_limits']);
        }

        return $service;
    }

    /** @param  array{per_payment_usd: int, per_day_usd: ?int}  $limits */
    private function limits(array $limits): string
    {
        $single = $this->number($limits['per_payment_usd']);

        return $limits['per_day_usd'] === null
            ? $single.' $ на операцию, без суточного и месячного лимита'
            : $single.' $ за операцию, '.$this->number($limits['per_day_usd']).' $ в сутки';
    }
}
