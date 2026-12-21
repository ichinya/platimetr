<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

final class BolotoQuote
{
    public const array RECEIPT = ['title' => 'ChatGPT Pro 200/X20', 'priceKop' => 1_570_000, 'paidKop' => 1_664_200];

    public const array CHECKOUT = ['title' => 'Gemini Pro', 'priceKop' => 199_000, 'sbpKop' => 210_940, 'cardKop' => 212_930];

    public const array FEES = [
        'sbp' => (self::RECEIPT['paidKop'] - self::RECEIPT['priceKop']) * 100 / self::RECEIPT['priceKop'],
        'card' => (self::CHECKOUT['cardKop'] - self::CHECKOUT['priceKop']) * 100 / self::CHECKOUT['priceKop'],
        'crypto' => 3,
    ];

    /** @return array{sbpFee: int, cardFee: int, receipt: bool, checkout: bool, sbp: int, card: int, crypto: int} */
    public static function calculate(int $price, bool $receipt, bool $checkout): array
    {
        $charge = static fn (string $method): int => intdiv($price * self::FEES[$method] + 50, 100);
        $sbp = match (true) {
            $receipt => self::RECEIPT['paidKop'],
            $checkout => self::CHECKOUT['sbpKop'],
            default => $price + $charge('sbp'),
        };
        $card = $checkout ? self::CHECKOUT['cardKop'] : $price + $charge('card');

        return [
            'sbpFee' => $sbp - $price, 'cardFee' => $card - $price,
            'receipt' => $receipt, 'checkout' => $checkout,
            'sbp' => $sbp, 'card' => $card, 'crypto' => $price - $charge('crypto'),
        ];
    }

    /** @return array{sbpFee:int,cardFee:int,receipt:bool,checkout:bool,sbp:int,card:int,crypto:int}|null */
    public static function forOffer(string $service, string $title, ?int $price, int $stock): ?array
    {
        if ($price === null || $stock < 1) {
            return null;
        }
        $receipt = $service === 'chatgpt' && $title === self::RECEIPT['title'] && $price === self::RECEIPT['priceKop'];
        $checkout = $service === 'gemini' && $title === self::CHECKOUT['title'] && $price === self::CHECKOUT['priceKop'];

        return self::calculate($price, $receipt, $checkout);
    }
}
