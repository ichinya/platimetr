<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Domains\Services\Data\PlanData;
use App\Domains\Services\Data\PlanPriceData;
use App\Domains\SnapshotData;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\Support\ParserResultData;
use UnexpectedValueException;

/** @implements HasPricingReference<array<string,mixed>,PlanData> */
final class CodexPricing implements CatalogParser, HasPricingReference
{
    public const string ACCEPT = 'text/html';

    public const SOURCE = 'https://chatgpt.com/ru-RU/codex/pricing/';

    public const REFERENCE = 'https://learn.chatgpt.com/docs/pricing.md';

    public const TOKENS = [
        'Free' => 'chatgpt.free',
        'Go' => 'chatgpt.go',
        'Plus' => 'chatgpt.plus',
        'Pro' => 'chatgpt.pro.5x',
    ];

    public function key(): string
    {
        return 'codex.pricing';
    }

    public function name(): string
    {
        return 'Тарифы Codex';
    }

    public function productSlug(): string
    {
        return 'chatgpt';
    }

    public function sourceUrl(): string
    {
        return self::SOURCE;
    }

    public function referenceUrl(): string
    {
        return self::REFERENCE;
    }

    public function catalogSource(): array
    {
        return ['name' => 'Тарифы ChatGPT и Codex', 'url' => 'https://learn.chatgpt.com/docs/pricing'];
    }

    public function catalogPlanName(string $variant): string
    {
        if (preg_match('/^chatgpt\.pro_(\d+)\.month$/D', $variant, $matches)) {
            return 'Pro '.$matches[1];
        }

        return match ($variant) {
            'chatgpt.free.free' => 'Free',
            'chatgpt.go.month' => 'Go',
            'chatgpt.plus.month' => 'Plus',
            default => throw new UnexpectedValueException('Неизвестный вариант Codex.'),
        };
    }

    /** @return ParserResultData<array<string, array{amount_minor: int, currency: string, is_minimum: bool}>> */
    public function parse(string $snapshot): ParserResultData
    {
        return new ParserResultData(CodexPage::parse($snapshot));
    }

    /**
     * @param  SnapshotData<array<string, array<string, mixed>>>  $result
     * @return ParserResultData<array<string, PlanData>>
     */
    public function applyReference(SnapshotData $result, string $reference): ParserResultData
    {
        $records = $result->toRecords();
        preg_match_all('~<PricingCard\b([^>]*)>(.*?)</PricingCard>~s', $reference, $cards, PREG_SET_ORDER);
        $variants = [];
        $seen = [];
        foreach ($cards as [, $attributes, $details]) {
            $name = CodexReference::attribute($attributes, 'name');
            if ($name === null || ! isset(self::TOKENS[$name])) {
                continue;
            }

            if (isset($seen[$name]) || CodexReference::attribute($attributes, 'interval') !== '/month') {
                throw new UnexpectedValueException("Неоднозначный тариф Codex {$name} в таблице USD.");
            }
            $seen[$name] = true;

            $amount = CodexPrice::verify($name, $records[$name], CodexReference::attribute($attributes, 'price'));

            $amounts = $name === 'Pro' ? CodexReference::proAmounts($details, $amount) : [$amount];
            foreach ($amounts as $index => $cents) {
                $code = $name === 'Pro' ? 'pro_'.intdiv($cents, 100) : strtolower($name);
                $free = $name === 'Free';
                $key = 'chatgpt.'.$code.($free ? '.free' : '.month');
                $variants[$key] = new PlanData(
                    name: $this->catalogPlanName($key),
                    price: new PlanPriceData($cents, $free ? null : 'P1M'),
                    metadata: [
                        'source_key' => $name === 'Pro' ? $code : self::TOKENS[$name],
                        'tax_behavior' => $free ? 'not_applicable' : 'unknown',
                        'page_price' => $index === 0 ? $records[$name] : null,
                    ],
                );
            }
        }

        if (count($seen) !== count(self::TOKENS)) {
            throw new UnexpectedValueException('В таблице USD отсутствуют индивидуальные тарифы Codex.');
        }

        ksort($variants);

        return new ParserResultData($variants);
    }
}
