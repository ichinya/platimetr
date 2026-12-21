<?php

declare(strict_types=1);

namespace App\Domains\Cards\Providers;

use App\Domains\Cards\CardCatalog;
use App\Domains\Cards\CardProvider;
use App\Domains\Cards\CardWriter;
use App\Domains\Cards\Data\CardData;
use App\Parsers\Cards\Altyn as AltynParser;
use App\Parsers\Cards\AltynRules;
use App\Parsers\Contracts\Parser;
use App\Parsers\Rates\CbrRateSnapshot;
use App\Parsers\Rates\CbrUsdRate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Plan from \App\Domains\Cards\Contracts\CardContract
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
    private const int ESTIMATED_MARKUP_BPS = 350;

    private const array LIMITS = ['per_payment_usd' => 'operation', 'per_day_usd' => 'day', 'per_month_usd' => 'month'];

    private const array FIXED_FEES = ['issue', 'maintenance'];

    private const array PERCENT_FEES = ['purchase', 'topup', 'withdrawal', 'transfer', 'stablecoin_withdrawal'];

    public static function service(): array
    {
        return [
            'name' => 'Алтын',
            'url' => AltynParser::SOURCE,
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
        ];
    }

    public static function sync(CardWriter $writer, array $service, ?Parser $parser): void
    {
        $plan = $writer->ensurePlan($service, new CardData(
            slug: 'altyn',
            name: 'Виртуальная USD',
            country: 'Сингапур',
            network: null,
            walletSupport: true,
            options: [
                'sourceDate' => '2026-12-03',
                'color' => '#e4b323',
                'dateLabel' => '03.12.2026 · личный кабинет',
                'sourceLabel' => 'Скриншот кабинета',
                'notes' => [
                    'Курс 85,91 ₽/$ из предоставленного скриншота 03.12.2026; это не текущая котировка.',
                    'Поддержка Apple Pay / Google Pay указана в кабинете карты; приём у конкретного продавца не гарантируется.',
                    'Баланс в рублях. Конвертация в момент оплаты по курсу кабинета. Для третьей валюты возможны ещё 1–3%.',
                    'Минимумы, срок действия и будущая стоимость перевыпуска не подтверждены.',
                ],
            ],
        ));

        if ($parser === null || $parser instanceof AltynParser) {
            self::syncTerms($plan, $writer);
        }
        if ($parser === null || $parser instanceof AltynRules) {
            $rules = self::latestRules();
            if ($rules !== null) {
                DB::table('card_plans')->where('id', $plan->id)->update(['rules' => json_encode($rules, JSON_THROW_ON_ERROR)]);
            }
        }
        if ($parser === null || $parser instanceof CbrUsdRate) {
            $estimate = self::rateEstimate();
            if ($estimate !== null) {
                $writer->estimateFromOfficialRate($plan->id, $estimate['effective_on'], $estimate['kopecks']);
            }
        }
    }

    /** @return array{checked_on:string,terms:array<string,array<string,mixed>>}|null */
    public static function latestTerms(): ?array
    {
        return CardCatalog::latestSnapshot(AltynParser::KEY, [
            AltynParser::SOURCE => AltynParser::REFERENCE,
            AltynParser::SECONDARY_SOURCE => AltynParser::SECONDARY_REFERENCE,
        ]);
    }

    /** @return array{checked_on:string,terms:array<string,array<string,mixed>>}|null */
    public static function latestRules(): ?array
    {
        return CardCatalog::latestSnapshot(AltynRules::KEY, [AltynRules::SOURCE => null]);
    }

    /**
     * @param  array<string, array{effective_on: string, rub_ten_thousandths: int, nominal: int}>|null  $rates
     * @return array{effective_on: string, cbr_units: int, kopecks: int, url: string}|null
     */
    public static function rateEstimate(?array $rates = null): ?array
    {
        $quote = ($rates ?? CbrRateSnapshot::latestRates())['USD'] ?? null;
        if ($quote === null) {
            return null;
        }

        $units = $quote['rub_ten_thousandths'];

        return [
            'effective_on' => $quote['effective_on'],
            'cbr_units' => $units,
            'kopecks' => intdiv($units * (10_000 + self::ESTIMATED_MARKUP_BPS) + 999_999, 1_000_000),
            'url' => 'https://www.cbr.ru/currency_base/daily/?UniDbQuery.Posted=True&UniDbQuery.To='.$quote['effective_on'],
        ];
    }

    /** @param object{id:int,provider_id:int,source_id:int} $plan */
    private static function syncTerms(object $plan, CardWriter $writer): void
    {
        $snapshot = self::latestTerms();
        if (! $snapshot) {
            return;
        }

        /** @var Terms $terms */
        $terms = $snapshot['terms'];
        $checked = (Carbon::createFromFormat('!d.m.Y', $snapshot['checked_on']) ?? throw new \UnexpectedValueException('Некорректная дата.'))->toDateString();
        DB::table('card_providers')->where('id', $plan->provider_id)->update([
            'wallet_operator' => $terms['wallet_bank']['name'] ?? null,
            'wallet_country' => $terms['wallet_bank']['country'] ?? null,
            'verification_details' => isset($terms['verification']) ? json_encode($terms['verification'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
        ]);

        self::syncLimits($plan, $writer, $checked, $terms['limits']);
        /** @var array<string,array{kopecks:int}> $fixed */
        $fixed = array_intersect_key($terms, array_flip(self::FIXED_FEES));
        foreach ($fixed as $operation => $fee) {
            $writer->fee($plan->id, $plan->source_id, $operation, 'RUB', $fee['kopecks']);
            unset($terms[$operation]);
        }
        /** @var array<string,array{bps:int,...}> $percentages */
        $percentages = array_intersect_key($terms, array_flip(self::PERCENT_FEES));
        foreach ($percentages as $operation => $fee) {
            $writer->fee($plan->id, $plan->source_id, $operation, 'RUB', bps: $fee['bps']);
            unset($fee['bps']);
            $terms[$operation] = $fee;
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

    /**
     * @param  object{id:int,provider_id:int,source_id:int}  $plan
     * @param  array<string,?int>  $limits
     */
    private static function syncLimits(object $plan, CardWriter $writer, string $checked, array $limits): void
    {
        foreach (self::LIMITS as $field => $period) {
            if (! array_key_exists($field, $limits)) {
                DB::table('card_limits')->where(['card_plan_id' => $plan->id, 'operation' => 'purchase', 'period' => $period, 'currency' => 'USD', 'method' => '*'])->delete();

                continue;
            }

            $max = $limits[$field];
            $writer->limit($plan->id, $plan->source_id, $checked, 'purchase', $period, 'USD', null, $max === null ? null : $max * 100);
        }
    }

    /** @return array{checked_on:string,terms:array<string,mixed>}|null */
    private function snapshot(): ?array
    {
        $plan = $this->plans[0];
        $provider = $this->provider;
        if ($plan->details === null) {
            return null;
        }
        /** @var array<string,array<string,mixed>> $terms */
        $terms = json_decode($plan->details, true, flags: JSON_THROW_ON_ERROR);
        $required = [...self::FIXED_FEES, ...self::PERCENT_FEES];
        if (array_diff($required, array_keys($plan->fees)) !== []) {
            return null;
        }
        foreach (self::FIXED_FEES as $operation) {
            $terms[$operation]['kopecks'] = $plan->fees[$operation]->fixed_minor;
        }
        foreach (self::PERCENT_FEES as $operation) {
            $terms[$operation]['bps'] = $plan->fees[$operation]->fee_bps;
        }
        foreach (self::LIMITS as $field => $period) {
            $limit = $plan->limits['purchase.'.$period] ?? null;
            if ($limit) {
                $terms['limits'][$field] = $limit->unlimited || $limit->maximum_minor === null ? null : intdiv($limit->maximum_minor, 100);
            }
        }
        if (! isset($terms['limits']['per_payment_usd']) || ! array_key_exists('per_day_usd', $terms['limits'])) {
            return null;
        }
        $terms['card'] += array_filter([
            'country' => $plan->issuer_country, 'currency' => $plan->currency, 'issuer' => $plan->issuer,
            'nfc' => $plan->apple_pay && $plan->google_pay ? true : null,
        ], static fn (mixed $value): bool => $value !== null);
        if ($provider->verification_details !== null) {
            $terms['verification'] = json_decode($provider->verification_details, true, flags: JSON_THROW_ON_ERROR);
        }
        if ($provider->wallet_operator !== null) {
            $terms['wallet_bank']['name'] = $provider->wallet_operator;
            $terms['wallet_bank']['country'] = $provider->wallet_country;
        }

        return ['checked_on' => Carbon::parse($plan->checked_at)->format('d.m.Y'), 'terms' => $terms];
    }

    /** @return array{checked_on:string,terms:array<string,mixed>}|null */
    private function rules(): ?array
    {
        /** @var array{checked_on:string,terms:array<string,mixed>}|null */
        return json_decode($this->plans[0]->rules ?? 'null', true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array{effective_on:string,rub_ten_thousandths:int}|null  $official
     * @return array{effective_on:string,kopecks:int,cbr_units:?int,url:string}|null
     */
    private function storedEstimate(?array $official = null): ?array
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
        $snapshot = $this->snapshot();
        $estimate = $this->storedEstimate($rates['USD'] ?? null);
        $rules = $this->rules();
        /** @var array{free_trial?:bool,zero_authorization?:bool} $subscriptions */
        $subscriptions = $rules['terms']['subscriptions'] ?? [];
        $warnings = [];
        if (($subscriptions['free_trial'] ?? null) === false) {
            $warnings[] = 'Бесплатный пробный период недоступен.';
        }
        if (($subscriptions['zero_authorization'] ?? null) === false) {
            $warnings[] = 'Проверка карты на 0 $ отклоняется.';
        }

        $card = $this->calculatorPlan($this->plans[0]);
        unset($card['promoIssueRub'], $card['promoCode']);
        $card['availableForCalculator'] = $snapshot !== null;
        $card['taxExemptions'] = ['suno' => 'Suno через Алтын — без налога'];
        $card['transferPercent'] = 0;
        $card['directToCard'] = true;
        $card['freeTrial'] = $subscriptions['free_trial'] ?? null;
        $card['zeroAuthorization'] = $subscriptions['zero_authorization'] ?? null;
        $card['subscriptionWarning'] = implode(' ', $warnings);
        $card['rulesUrl'] = $rules ? AltynRules::SOURCE : null;
        $card['rateIsEstimated'] = $estimate !== null;
        $card['rateSourceUrl'] = $estimate['url'] ?? null;
        $card['rateLabel'] = $estimate ? 'примерный курс на '.$estimate['effective_on'] : 'курс ещё не загружен';
        $card['notes'] = ['Уточните курс в разделе «Тарифы и лимиты» кошелька перед оплатой.', ...$warnings];
        if ($snapshot) {
            /** @var Terms $terms */
            $terms = $snapshot['terms'];
            $card = $this->withConditions($card, $terms, $snapshot['checked_on']);
        }

        return [
            'cardPlans' => [$card], 'altynCard' => $snapshot,
            'altynRate' => $estimate, 'altynRules' => $rules,
        ];
    }

    /**
     * @param  array{rateLabel:string,notes:list<string>,...<string,mixed>}  $card
     * @param  Terms  $terms
     * @return array<string,mixed>
     */
    private function withConditions(array $card, array $terms, string $checked): array
    {
        $domain = ($terms['comparison']['domains_agree'] ?? false) ? 'https://altyn.one' : 'https://altyn.in';
        $card['sourceLabel'] = 'Алтын · карта и FAQ';
        $card['sourceUrl'] = $domain.'/card/';
        $card['referenceUrl'] = $domain.'/faq/';
        $card['dateLabel'] = 'Условия на '.$checked.' · '.$card['rateLabel'];
        $card['monthlyUsd'] = 0;
        $card['maintenanceRub'] = $terms['maintenance']['kopecks'] / 100;
        $card['notes'][] = 'По условиям карты — '.$this->limits($terms['limits']).'.';
        $article = $terms['article_limits'] ?? null;
        $limit = $terms['limits']['per_payment_usd'];
        if (($article['verified'] ?? false) && isset($article['per_payment_usd']) && $article['per_payment_usd'] !== $limit) {
            $card['paymentLimitUsd'] = min($limit, $article['per_payment_usd']);
            $card['notes'][] = 'В статье Алтына указан другой лимит на операцию — '.$this->number($article['per_payment_usd']).' $. В расчёте используем меньший лимит.';
        }
        $card['notes'][] = 'Оплата в третьей валюте — '.$this->details($terms)['Оплата в третьей валюте'].'.';

        return $card;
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

        $snapshot = $this->snapshot();
        $estimate = $this->storedEstimate();
        /** @var Terms|null $terms */
        $terms = $snapshot['terms'] ?? null;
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
        if ($snapshot === null) {
            return $service;
        }

        return $this->appendDetails($service, $terms);
    }

    /**
     * @param  Terms  $terms
     * @param  array{sources:array<string,string>,...<string,mixed>}  $service
     * @return array<string,mixed>
     */
    private function appendDetails(array $service, array $terms): array
    {
        $bank = $terms['wallet_bank'] ?? null;
        if ($bank) {
            $service['wallet_bank'] = 'КБ «'.$bank['name'].'», '.$bank['country'].', лицензия №'.$bank['license'].'.';
            if ([$bank['name'], $bank['license']] === ['Черноморский банк развития', '011']) {
                $service['wallet_bank'] .= ' Город Сухум, ул. Лакоба, 35.';
                $service['sources']['Реквизиты банка'] = 'https://www.bsdbank.com/ru/rekvizity';
            }
        }
        $service['details'] = $this->details($terms);
        $service['confirmation'] = $terms['card']['confirmation'] ?? null;
        $service['limits'] = $this->limits($terms['limits']);
        $article = $terms['article_limits'] ?? null;
        if (($article['verified'] ?? false) && ! ($article['agree'] ?? false)
            && isset($article['per_payment_usd']) && array_key_exists('per_day_usd', $article)) {
            $service['article_limit'] = $this->limits($article);
        }

        return $service;
    }

    /**
     * @param  Terms  $terms
     * @return array<string,string>
     */
    private function details(array $terms): array
    {
        $fx = $terms['third_currency'];
        $topup = $terms['topup'];

        return [
            'Способы пополнения' => isset($topup['methods']) ? implode(' · ', $topup['methods']) : 'Уточните в кошельке',
            'Пополнение кошелька' => $this->number($topup['bps'] / 100).'%'.(($topup['own_accounts_only'] ?? false) ? '. Банковские переводы только со своих счетов.' : ''),
            'Вывод себе' => $this->number($terms['withdrawal']['bps'] / 100).'%',
            'Перевод другому человеку' => $this->number($terms['transfer']['bps'] / 100).'%',
            'Вывод в стейблкоинах' => $this->number($terms['stablecoin_withdrawal']['bps'] / 100).'% + комиссия сети',
            'Оплата в третьей валюте' => $this->number($fx['min_bps'] / 100).'–'.$this->number($fx['max_bps'] / 100).'%, в среднем '.$this->number($fx['average_min_bps'] / 100).'–'.$this->number($fx['average_max_bps'] / 100).'%',
        ];
    }

    /** @param  array{per_payment_usd: int, per_day_usd: ?int,...}  $limits */
    private function limits(array $limits): string
    {
        $single = $this->number($limits['per_payment_usd']);

        return $limits['per_day_usd'] === null
            ? $single.' $ на операцию, без суточного и месячного лимита'
            : $single.' $ за операцию, '.$this->number($limits['per_day_usd']).' $ в сутки';
    }
}
