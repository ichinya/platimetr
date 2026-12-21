<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use Dom\HTMLDocument;
use UnexpectedValueException;

final class LachugaPage
{
    /** @return array{cards: list<array<string, mixed>>, chips: list<array<string, mixed>>, unavailable?: bool,...} */
    public static function read(string $html): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $stream = '';
        foreach ($document->querySelectorAll('script:not([src])') as $script) {
            if (! preg_match('/^self\.__next_f\.push\((\[1,.*\])\);?$/sD', trim((string) $script->textContent), $match)) {
                continue;
            }

            $chunk = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
            if (is_string($chunk[1] ?? null)) {
                $stream .= $chunk[1];
            }
        }

        foreach (explode("\n", $stream) as $row) {
            if (! str_contains($row, '"cards"') || ! preg_match('/^[0-9a-f]+:(.+)$/D', $row, $match)) {
                continue;
            }
            $tree = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
            $catalog = self::catalogNode((array) $tree);
            if ($catalog !== null) {
                return $catalog;
            }
        }

        throw new UnexpectedValueException('На странице Лачуги не найден каталог с ценами.');
    }

    /**
     * @param  array<array-key, mixed>  $node
     * @return array{cards:list<array<string,mixed>>,chips:list<array<string,mixed>>,unavailable?:bool,...}|null
     */
    private static function catalogNode(array $node): ?array
    {
        if (is_array($node['cards'] ?? null) && is_array($node['chips'] ?? null)) {
            /** @var array{cards:list<array<string,mixed>>,chips:list<array<string,mixed>>,unavailable?:bool,...} */
            return $node;
        }

        foreach ($node as $child) {
            if (is_array($child) && ($catalog = self::catalogNode($child)) !== null) {
                return $catalog;
            }
        }

        return null;
    }
}
