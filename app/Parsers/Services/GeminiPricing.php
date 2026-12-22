<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Domains\Services\Data\PlanData;
use App\Domains\Services\Data\PlanPriceData;
use App\Domains\SnapshotData;
use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\Support\ParserResultData;
use App\Parsers\Support\ServicePricing;
use Dom\Element;
use UnexpectedValueException;

/** @implements HasPricingReference<PlanData,PlanData> */
final class GeminiPricing extends ServicePricing implements HasPricingReference
{
    public const string ACCEPT = 'text/html';

    public const string SOURCE = 'https://gemini.google/us/subscriptions/?hl=en';

    public const string REFERENCE = 'https://one.google.com/intl/en_us/about/google-ai-plans/';

    public const string REFERENCE_ACCEPT = 'text/html';

    protected const string SERVICE = 'Gemini';

    protected const array PLANS = ['Plus', 'Pro', 'Ultra 5x', 'Ultra 20x'];

    protected const bool FREE = true;

    public function referenceUrl(): string
    {
        return self::REFERENCE;
    }

    public function catalogPlanName(string $variant): string
    {
        return $variant === 'gemini.pro.year' ? 'Pro (год)' : parent::catalogPlanName($variant);
    }

    /**
     * @param  SnapshotData<array<string,PlanData>>  $result
     * @return ParserResultData<array<string,PlanData>>
     */
    public function applyReference(SnapshotData $result, string $reference): ParserResultData
    {
        $records = $result->toRecords();
        $switches = $this->document($reference)->querySelectorAll('input#tabs-calc-ai-pro-billing');
        /** @var Element|null $switch */
        $switch = $switches->item(0);
        $monthly = $switch?->previousElementSibling;
        $annual = $switch?->nextElementSibling;
        if (count($switches) !== 1 || $monthly?->getAttribute('for') !== 'tabs-calc-ai-pro-billing'
            || ! preg_match('/^Monthly \(\$([\d.]+)\)$/D', $this->text($monthly->textContent), $month)
            || ! preg_match('/^Annual \(\$([\d.]+)\)$/D', $this->text($annual?->textContent), $year)
            || $this->cents($month[1]) !== ($records['gemini.pro.month']->price->cents ?? null)
            || $this->cents($year[1]) <= $this->cents($month[1])) {
            throw new UnexpectedValueException('Проверьте месячную и годовую цены Google AI Pro в Google One.');
        }

        $records['gemini.pro.year'] = new PlanData(
            name: $this->catalogPlanName('gemini.pro.year'),
            price: new PlanPriceData($this->cents($year[1]), 'P1Y'),
            fromReference: true,
        );

        return new ParserResultData($records);
    }

    protected function prices(string $snapshot): iterable
    {
        $page = $this->document($snapshot);
        foreach ($page->querySelectorAll('[class*="_cardLogoText_"]') as $heading) {
            $title = $this->text($heading->textContent);
            if (! in_array($title, ['Free', 'Google AI Plus', 'Google AI Pro', 'Google AI Ultra'], true)) {
                continue;
            }
            $card = $heading->parentElement?->parentElement;
            /** @var Element $price */
            foreach ($card?->querySelectorAll('[class*="_cardPricingTitle_"]') ?? [] as $price) {
                if (! preg_match('/^\$([\d.]+) per month(?: with a Google Account)?$/D', $this->text($price->textContent), $parts)) {
                    continue;
                }
                $name = str_replace('Google AI ', '', $title);
                if ($name === 'Ultra') {
                    $name .= ' '.$price->getAttribute('data-tier-price');
                }
                yield [$name, $name === 'Free' ? 'free' : 'month', $this->cents($parts[1])];
            }
        }
    }
}
