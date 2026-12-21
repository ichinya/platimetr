<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use UnexpectedValueException;

final class CodexCard
{
    /** @return array{string,array{amount_minor:int,currency:string,is_minimum:bool}} */
    public static function read(mixed $card): array
    {
        $name = $card['name'] ?? null;
        $prices = $card['prices'] ?? null;
        if (! is_string($name) || ! isset(CodexPricing::TOKENS[$name])
            || ! is_array($prices) || array_keys($prices) !== [0]) {
            throw new UnexpectedValueException('Неизвестный или повторяющийся тариф Codex.');
        }

        $price = reset($prices);
        if (($price['priceToken'] ?? null) !== CodexPricing::TOKENS[$name]
            || ! is_string($price['description'] ?? null) || trim($price['description']) !== 'в месяц'
            || ($price['priceHeader'] ?? '') !== ($name === 'Pro' ? 'От' : '')) {
            throw new UnexpectedValueException("Проверьте условия и период оплаты Codex {$name}.");
        }

        $amount = CodexPrice::money($price['amount'] ?? null);
        CodexPrice::validateAmount($name, $amount['amount_minor']);

        return [$name, $amount + ['is_minimum' => $name === 'Pro']];
    }
}
