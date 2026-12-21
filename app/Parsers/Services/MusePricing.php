<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Support\ServicePricing;
use UnexpectedValueException;

final class MusePricing extends ServicePricing
{
    public const string SOURCE = 'https://www.meta.com/en-gb/help/subscriptions/1021145227643680/';

    protected const string SERVICE = 'Muse AI';

    protected const array PLANS = ['Power', 'Max'];

    protected function prices(string $snapshot): iterable
    {
        $page = $this->document($snapshot);
        if (! str_contains($page->title, 'About Muse subscriptions')) {
            throw new UnexpectedValueException('Нет статьи Meta о подписках Muse.');
        }
        $text = $this->text($page->body?->textContent);
        $text = str_replace('\\', '', $text);
        preg_match_all('~\b(Power|Max) plan \(USD ([\d.]+)/month\)~', $text, $matches, PREG_SET_ORDER);
        $seen = [];
        foreach ($matches as [, $name, $price]) {
            $amount = $this->cents($price);
            if (($seen[$name] ?? null) !== $amount) {
                $seen[$name] = $amount;
                yield [$name, 'month', $amount];
            }
        }
    }
}
