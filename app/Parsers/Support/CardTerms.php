<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Domains\Pricing\PriceValues;
use App\Parsers\Contracts\Parser;
use Dom\Element;
use Dom\HTMLDocument;
use UnexpectedValueException;

abstract class CardTerms implements Parser
{
    public const string KEY = '';

    public const string SOURCE = '';

    public function key(): string
    {
        return static::KEY;
    }

    public function productSlug(): string
    {
        return explode('.', static::KEY, 2)[0];
    }

    public function sourceUrl(): string
    {
        return static::SOURCE;
    }

    protected static function one(HTMLDocument|Element $parent, string $selector): Element
    {
        $nodes = $parent->querySelectorAll($selector);
        if ($nodes->length !== 1 || ! ($nodes[0] instanceof Element)) {
            throw new UnexpectedValueException('Изменилась страница '.static::KEY.'. Проверьте раздел '.$selector.'.');
        }

        return $nodes[0];
    }

    protected static function text(Element $element): string
    {
        return trim((string) preg_replace('/[\s\x{200B}]+/u', ' ', (string) $element->textContent));
    }

    /** Денежные суммы в минимальных единицах, проценты в базисных пунктах. */
    protected static function amount(string $text, string $pattern): int
    {
        if (preg_match_all($pattern, $text, $matches) !== 1
            || ! preg_match('/^(\d{1,8}|\d{1,3}(?: \d{3}){1,2})(?:[.,](\d{1,2}))?$/D', $matches[1][0], $parts)) {
            throw new UnexpectedValueException('Не удалось однозначно определить сумму или ставку '.static::KEY.'.');
        }

        return PriceValues::hundredths(str_replace(' ', '', $parts[1]), $parts[2] ?? '');
    }

    protected static function positiveAmount(string $text, string $pattern): int
    {
        $amount = self::amount($text, $pattern);
        if ($amount === 0) {
            throw new UnexpectedValueException('Значение должно быть положительным для '.static::KEY.'.');
        }

        return $amount;
    }
}
