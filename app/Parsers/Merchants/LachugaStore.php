<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use App\Parsers\Contracts\MerchantParser;
use App\Parsers\Support\ParserResultData;
use UnexpectedValueException;

final class LachugaStore implements MerchantParser
{
    public const string KEY = 'lachuga.catalog';

    public const string SOURCE = 'https://lachuga.shop/shop';

    public const string ACCEPT = 'text/html';

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return 'Лачуга · подписки и аккаунты';
    }

    public function productSlug(): string
    {
        return 'lachuga';
    }

    public function sourceUrl(): string
    {
        return self::SOURCE;
    }

    public function shouldSync(string $origin, ?string $sourceUrl): bool
    {
        return $sourceUrl !== null;
    }

    /** @return ParserResultData<array<string, array<string, mixed>>> */
    public function parse(string $snapshot): ParserResultData
    {
        $catalog = LachugaPage::read($snapshot);
        $cards = $catalog['cards'];
        $counts = array_column($catalog['chips'], 'count', 'slug');
        if (($catalog['unavailable'] ?? false) || ($counts['all'] ?? null) !== count($cards)) {
            throw new UnexpectedValueException('Каталог Лачуги недоступен или загружен не полностью.');
        }

        $records = [];
        $seen = [];
        $services = LachugaSections::services($cards);
        foreach ($cards as $card) {
            $type = $card['topCategorySlug'] ?? null;
            if (! is_string($type)) {
                throw new UnexpectedValueException('У товара Лачуги отсутствует раздел.');
            }
            $resolved = LachugaCategory::resolve($type, $card['name'] ?? null, $card['categoryName'] ?? null, $services);
            if ($resolved === null) {
                continue;
            }
            [$slug,$title,$category,$variants] = LachugaOffer::read($card, $resolved[0]);
            $fallback = $resolved[1];
            if (isset($seen[$slug])) {
                throw new UnexpectedValueException('Проверьте название, адрес и варианты товара Лачуги.');
            }
            $seen[$slug] = $type;
            foreach (LachugaVariant::records($card, $variants, $slug, $title, $category, $fallback) as $id => $item) {
                if (isset($records[$id])) {
                    throw new UnexpectedValueException("Проверьте срок, наличие и цены Лачуги для {$slug}.");
                }
                $records[$id] = $item;
            }
        }

        LachugaSections::verify($counts, $seen);

        return new ParserResultData($records);
    }
}
