<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use App\Domains\Merchants\OfferType;
use App\Parsers\Contracts\MerchantParser;
use Dom\HTMLDocument;
use UnexpectedValueException;

final class LachugaStore implements MerchantParser
{
    public const string KEY = 'lachuga.catalog';

    public const string SOURCE = 'https://lachuga.shop/shop';

    public const string ACCEPT = 'text/html';

    private const array TYPES = [
        'podpiska-na-vash-akkaunt' => OfferType::Own,
        'gotovye-akkaunty-neyrosetey' => OfferType::Account,
    ];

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

    /** @return array<string, array<string, mixed>> */
    public function parse(string $snapshot): array
    {
        $catalog = $this->readCatalog($snapshot);
        $cards = $catalog['cards'];
        $counts = array_column($catalog['chips'], 'count', 'slug');
        if (($catalog['unavailable'] ?? false) || ($counts['all'] ?? null) !== count($cards)) {
            throw new UnexpectedValueException('Каталог Лачуги недоступен или загружен не полностью.');
        }

        $records = [];
        $seen = [];
        $services = [];
        foreach ($cards as $card) {
            if (isset(self::TYPES[$card['topCategorySlug'] ?? '']) && is_string($card['categoryName'] ?? null)) {
                $services[mb_strtolower(trim($card['categoryName']))] = trim($card['categoryName']);
            }
        }
        foreach ($cards as $card) {
            $type = $card['topCategorySlug'] ?? null;
            if (! is_string($type)) {
                throw new UnexpectedValueException('У товара Лачуги отсутствует раздел.');
            }
            $slug = $card['slug'] ?? null;
            $title = $card['name'] ?? null;
            $category = $card['categoryName'] ?? null;
            $fallback = self::TYPES[$type] ?? null;
            if ($type === 'razovye-uslugi' && is_string($title) && OfferType::mentionsKyc($title)) {
                $category = $this->verificationService($services, $category, $title);
                $fallback = $category === null ? null : OfferType::Kyc;
            }
            if ($fallback === null) {
                continue;
            }
            $variants = $card['variants'] ?? null;
            if (! is_string($slug) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)
                || ! is_string($title) || trim($title) === '' || ! is_string($category) || trim($category) === ''
                || ! is_array($variants) || ! array_is_list($variants) || ! $variants || isset($seen[$slug])) {
                throw new UnexpectedValueException('Проверьте название, адрес и варианты товара Лачуги.');
            }
            $seen[$slug] = $type;

            $summary = is_string($card['summary'] ?? null) ? $card['summary'] : '';
            $access = str_contains($slug, '-invite') ? OfferType::Invite : OfferType::classify($title, $fallback, $summary);
            $conditions = json_encode([$card['summary'] ?? '', $card['publicDetails'] ?? []], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $requirement = match (true) {
                (bool) preg_match('/данн\p{L}* сесси/iu', $conditions) => 'session',
                (bool) preg_match('/оператор.{0,180}(?:войти|вход|доступ к аккаунту)/iu', $conditions) => 'login',
                default => null,
            };

            foreach ($variants as $variant) {
                $id = $variant['id'] ?? null;
                $price = $variant['priceCents'] ?? null;
                $crypto = $variant['cryptoPriceCents'] ?? null;
                $available = $variant['available'] ?? null;
                $days = $variant['durationDays'] ?? null;
                if (! is_string($id) || ! preg_match('/^[a-z0-9-]+$/D', $id) || isset($records[$id])
                    || ! is_bool($available) || ($days !== null && (! is_int($days) || $days < 1))
                    || ($available && (! is_int($price) || $price <= 0))
                    || ($available && $crypto !== null && (! is_int($crypto) || $crypto <= 0))) {
                    throw new UnexpectedValueException("Проверьте срок, наличие и цены Лачуги для {$slug}.");
                }

                $records[$id] = [
                    'category' => trim($category), 'title' => trim($title), 'sourceSlug' => $slug,
                    'variant' => $id, 'days' => $access === OfferType::Kyc ? null : $days,
                    'access' => $access->value, 'kycIncluded' => $access->includesKyc($title.' '.$summary),
                    'available' => $available,
                    'priceKop' => $available ? $price : null, 'cryptoKop' => $available ? $crypto : null,
                    'requirement' => $requirement,
                ];
            }
        }

        $actual = array_count_values($seen);
        foreach (array_keys(self::TYPES) as $type) {
            if (($counts[$type] ?? 0) !== ($actual[$type] ?? 0)) {
                throw new UnexpectedValueException('Число товаров не совпадает с данными разделов Лачуги.');
            }
        }
        if (! array_intersect_key($actual, self::TYPES)) {
            throw new UnexpectedValueException('В каталоге Лачуги не найдены подписки.');
        }

        return $records;
    }

    /** @param array<string, string> $services */
    private function verificationService(array $services, mixed $category, string $title): ?string
    {
        if (is_string($category) && isset($services[mb_strtolower($category)])) {
            return $services[mb_strtolower($category)];
        }
        foreach ($services as $name) {
            if ($name !== '' && preg_match('/\b'.preg_quote($name, '/').'\b/iu', $title)) {
                return $name;
            }
        }

        return null;
    }

    /** @return array{cards: list<array<string, mixed>>, chips: list<array<string, mixed>>, unavailable?: bool} */
    private function readCatalog(string $html): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $stream = '';
        foreach ($document->querySelectorAll('script:not([src])') as $script) {
            if (preg_match('/^self\.__next_f\.push\((\[1,.*\])\);?$/sD', trim($script->textContent), $match)) {
                $chunk = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
                if (is_string($chunk[1] ?? null)) {
                    $stream .= $chunk[1];
                }
            }
        }

        foreach (explode("\n", $stream) as $row) {
            if (! str_contains($row, '"cards"') || ! preg_match('/^[0-9a-f]+:(.+)$/D', $row, $match)) {
                continue;
            }
            $tree = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
            $catalog = is_array($tree) ? $this->catalogNode($tree) : null;
            if ($catalog !== null) {
                return $catalog;
            }
        }

        throw new UnexpectedValueException('На странице Лачуги не найден каталог с ценами.');
    }

    /**
     * @param  array<array-key, mixed>  $node
     * @return array<string, mixed>|null
     */
    private function catalogNode(array $node): ?array
    {
        if (is_array($node['cards'] ?? null) && is_array($node['chips'] ?? null)) {
            return $node;
        }

        foreach ($node as $child) {
            if (is_array($child) && ($catalog = $this->catalogNode($child)) !== null) {
                return $catalog;
            }
        }

        return null;
    }
}
