<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

final class BolotoQuote
{
    public const array RECEIPT = ['title' => 'ChatGPT Pro 200/X20', 'priceKop' => 1_570_000, 'paidKop' => 1_664_200];

    public const array CHECKOUT = ['title' => 'Gemini Pro', 'priceKop' => 199_000, 'sbpKop' => 210_940, 'cardKop' => 212_930];

    public const array METHODS = [
        'sbp' => ['fee_bps' => (self::RECEIPT['paidKop'] - self::RECEIPT['priceKop']) * 10_000 / self::RECEIPT['priceKop'], 'fee_basis' => 'base'],
        'card' => ['fee_bps' => (self::CHECKOUT['cardKop'] - self::CHECKOUT['priceKop']) * 10_000 / self::CHECKOUT['priceKop'], 'fee_basis' => 'base'],
        'crypto' => ['fee_bps' => -300, 'fee_basis' => 'base'],
    ];

    /** @return array{sbpFee:int,cardFee:int,receipt:bool,checkout:bool,sbp:int,card:int,crypto:int}|null */
    public static function forOffer(string $service, string $title, ?int $price, int $stock): ?array
    {
        if ($price === null || $stock < 1) {
            return null;
        }
        $receipt = $service === 'chatgpt' && $title === self::RECEIPT['title'] && $price === self::RECEIPT['priceKop'];
        $checkout = $service === 'gemini' && $title === self::CHECKOUT['title'] && $price === self::CHECKOUT['priceKop'];

        $observed = match (true) {
            $receipt => ['sbp' => self::RECEIPT['paidKop']],
            $checkout => ['sbp' => self::CHECKOUT['sbpKop'], 'card' => self::CHECKOUT['cardKop']],
            default => [],
        };

        /** @var array{sbp:int,card:int,crypto:int,sbpFee:int,cardFee:int} $quote */
        $quote = MerchantPricing::quote($price, self::METHODS, $observed);

        return $quote + ['receipt' => $receipt, 'checkout' => $checkout];
    }
}
