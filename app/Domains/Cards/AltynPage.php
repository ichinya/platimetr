<?php

declare(strict_types=1);

namespace App\Domains\Cards;

/** @phpstan-import-type Terms from \App\Domains\Cards\Providers\Altyn */
final class AltynPage
{
    /**
     * @param  array{sources:array<string,string>,bank:string,...<string,mixed>}  $service
     * @param  array{checked_on:string,terms:array<string,mixed>}|null  $snapshot
     * @param  array{effective_on:string,kopecks:int,cbr_units:?int,url:string}|null  $estimate
     * @return array<string,mixed>
     */
    public static function build(array $service, ?array $snapshot, ?array $estimate): array
    {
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

        return AltynDetails::append($service, $terms);
    }
}
