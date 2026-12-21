<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Support\ServicePricing;
use Dom\Element;

final class GrokPricing extends ServicePricing
{
    public const string SOURCE = 'https://docs.grok.com/x-subscription/pricing';

    protected const string SERVICE = 'Grok';

    protected const array PLANS = ['Plus', 'Premium', 'Super', 'Ultra'];

    protected const bool FREE = true;

    protected const bool YEARLY = true;

    protected function prices(string $snapshot): iterable
    {
        /** @var Element $table */
        foreach ($this->document($snapshot)->querySelectorAll('table') as $table) {
            $columns = $table->querySelectorAll('thead th');
            if ($columns->item(1)?->textContent !== 'Monthly' || $columns->item(2)?->textContent !== 'Annual') {
                continue;
            }

            /** @var Element $row */
            foreach ($table->querySelectorAll('tbody tr') as $row) {
                $cells = $row->querySelectorAll('td');
                $name = $cells->item(0)?->textContent;
                $month = $cells->item(1)->textContent ?? '';
                $year = $cells->item(2)->textContent ?? '';
                if ($name === 'Free' && $month === '$0' && $year === '$0') {
                    yield ['Free', 'free', 0];

                    continue;
                }
                if (! in_array($name, self::PLANS, true)
                    || ! preg_match('~^\$([\d.]+)/mo$~D', $month, $monthly)
                    || ! preg_match('~^\$([\d.]+)/yr(?: \(\$[\d.]+/mo\))?$~D', $year, $annual)) {
                    continue;
                }

                yield [$name, 'month', $this->cents($monthly[1])];
                yield [$name, 'year', $this->cents($annual[1])];
            }
        }
    }
}
