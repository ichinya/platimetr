<?php

declare(strict_types=1);

namespace App\Domains\Pricing;

use UnexpectedValueException;

final class Currency
{
    public static function validate(string $code): void
    {
        if (! preg_match('/^[A-Z]{3}$/D', $code)) {
            throw new UnexpectedValueException('Код валюты должен состоять из трёх заглавных латинских букв.');
        }
    }
}
