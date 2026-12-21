<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Support\ServicePricing;
use Dom\Element;

final class CursorPricing extends ServicePricing
{
    public const string SOURCE = 'https://docs.grok.com/build/agents-window/help/account-and-billing/pricing';

    protected const string SERVICE = 'Cursor';

    protected const array PLANS = ['Plus', 'Premium', 'Super', 'Ultra'];

    protected const bool YEARLY = true;

    protected const bool FREE = true;

    public function catalogSource(): array
    {
        return ['name' => 'Тарифы Cursor / Grok Build', 'url' => self::SOURCE];
    }

    protected function prices(string $snapshot): iterable
    {
        $page = $this->document($snapshot);
        /** @var Element $table */
        foreach ($page->querySelectorAll('table') as $table) {
            $columns = $table->querySelectorAll('thead th');
            if ($columns->item(1)?->textContent !== 'Price' || $columns->item(2)?->textContent !== 'Included usage') {
                continue;
            }

            /** @var Element $row */
            foreach ($table->querySelectorAll('tbody tr') as $row) {
                $cells = $row->querySelectorAll('td');
                $name = $cells->item(0)?->textContent;
                $price = $cells->item(1)->textContent ?? '';
                if ($name === 'Free' && $price === '$0') {
                    yield ['Free', 'free', 0];

                    continue;
                }
                if (! in_array($name, self::PLANS, true) || ! preg_match('~^\$([\d.]+)/mo$~D', $price, $monthly)) {
                    continue;
                }

                yield [$name, 'month', $this->cents($monthly[1])];
            }
        }
        foreach ($page->querySelectorAll('p') as $paragraph) {
            $text = $this->text($paragraph->textContent);
            if (! str_starts_with($text, 'Annual billing is ')) {
                continue;
            }
            preg_match_all('~\$(\d{1,3}(?:,\d{3})*|\d+)(\.\d{1,2})?/yr for (Plus|Premium|Super|Ultra)\b~', $text, $annual, PREG_SET_ORDER);
            foreach ($annual as [, $whole, $fraction, $name]) {
                yield [$name, 'year', $this->cents(str_replace(',', '', $whole).$fraction)];
            }
        }
    }
}
