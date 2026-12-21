<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use Dom\HTMLDocument;
use UnexpectedValueException;

final class AltynFees
{
    /**
     * @param  array<string,string>  $card
     * @param  array<string,string>  $fees
     * @return array{int,int}
     */
    public static function verify(array $card, array $fees, mixed $expected): array
    {
        $issue = AltynAmounts::rubles($card['Выпуск'] ?? '', true);
        $maintenance = AltynAmounts::rubles($card['Обслуживание'] ?? '');
        $purchase = AltynAmounts::percent($card['Комиссия за оплату'] ?? '');
        if ($issue !== $expected || $issue !== AltynAmounts::rubles($fees['Выпуск карты USD'] ?? '', true)) {
            throw new UnexpectedValueException('Цена выпуска Алтына на странице карты и в FAQ расходится.');
        }
        if ($maintenance !== AltynAmounts::rubles($fees['Обслуживание карт'] ?? '')
            || $purchase !== AltynAmounts::percent($fees['Оплата картой и по QR'] ?? '')) {
            throw new UnexpectedValueException('Комиссии Алтына в таблицах карты USD и кошелька расходятся.');
        }

        return [$maintenance, $purchase];
    }

    /**
     * @param  array<string,string>  $fees
     * @return array<string,array<string,mixed>>
     */
    public static function wallet(array $fees, HTMLDocument $document): array
    {
        return [
            'topup' => ['bps' => AltynAmounts::percent($fees['Пополнение кошелька'] ?? '')] + AltynFeatures::funding($document),
            'withdrawal' => ['bps' => AltynAmounts::percent($fees['Вывод себе'] ?? '')],
            'transfer' => ['bps' => AltynAmounts::percent($fees['Перевод другому человеку'] ?? '')],
            'stablecoin_withdrawal' => ['bps' => AltynAmounts::percent($fees['Вывод в стейблкоинах'] ?? '', true), 'network_fee_extra' => true],
        ];
    }
}
