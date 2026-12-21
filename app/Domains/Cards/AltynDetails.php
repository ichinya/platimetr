<?php

declare(strict_types=1);

namespace App\Domains\Cards;

/** @phpstan-import-type Terms from \App\Domains\Cards\Providers\Altyn */
final class AltynDetails
{
    /**
     * @param  Terms  $terms
     * @param  array{sources:array<string,string>,...<string,mixed>}  $service
     * @return array<string,mixed>
     */
    public static function append(array $service, array $terms): array
    {
        $bank = $terms['wallet_bank'] ?? null;
        if ($bank) {
            $service['wallet_bank'] = 'КБ «'.$bank['name'].'», '.$bank['country'].', лицензия №'.$bank['license'].'.';
            if ([$bank['name'], $bank['license']] === ['Черноморский банк развития', '011']) {
                $service['wallet_bank'] .= ' Город Сухум, ул. Лакоба, 35.';
                $service['sources']['Реквизиты банка'] = 'https://www.bsdbank.com/ru/rekvizity';
            }
        }
        $service['details'] = self::details($terms);
        $service['confirmation'] = $terms['card']['confirmation'] ?? null;
        $service['limits'] = self::limits($terms['limits']);
        $article = $terms['article_limits'] ?? null;
        if (($article['verified'] ?? false) && ! ($article['agree'] ?? false)
            && isset($article['per_payment_usd']) && array_key_exists('per_day_usd', $article)) {
            $service['article_limit'] = self::limits($article);
        }

        return $service;
    }

    /**
     * @param  Terms  $terms
     * @return array<string,string>
     */
    private static function details(array $terms): array
    {
        $fx = $terms['third_currency'];
        $topup = $terms['topup'];

        return [
            'Способы пополнения' => isset($topup['methods']) ? implode(' · ', $topup['methods']) : 'Уточните в кошельке',
            'Пополнение кошелька' => CardCharges::number($topup['bps'] / 100).'%'.(($topup['own_accounts_only'] ?? false) ? '. Банковские переводы только со своих счетов.' : ''),
            'Вывод себе' => CardCharges::number($terms['withdrawal']['bps'] / 100).'%',
            'Перевод другому человеку' => CardCharges::number($terms['transfer']['bps'] / 100).'%',
            'Вывод в стейблкоинах' => CardCharges::number($terms['stablecoin_withdrawal']['bps'] / 100).'% + комиссия сети',
            'Оплата в третьей валюте' => CardCharges::number($fx['min_bps'] / 100).'–'.CardCharges::number($fx['max_bps'] / 100).'%, в среднем '.CardCharges::number($fx['average_min_bps'] / 100).'–'.CardCharges::number($fx['average_max_bps'] / 100).'%',
        ];
    }

    /** @param  array{per_payment_usd: int, per_day_usd: ?int,...}  $limits */
    private static function limits(array $limits): string
    {
        $single = CardCharges::number($limits['per_payment_usd']);

        return $limits['per_day_usd'] === null
            ? $single.' $ на операцию, без суточного и месячного лимита'
            : $single.' $ за операцию, '.CardCharges::number($limits['per_day_usd']).' $ в сутки';
    }
}
