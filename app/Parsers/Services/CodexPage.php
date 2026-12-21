<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use Dom\HTMLDocument;
use UnexpectedValueException;

final class CodexPage
{
    /** @return array<string, array{amount_minor: int, currency: string, is_minimum: bool}> */
    public static function parse(string $snapshot): array
    {
        $document = HTMLDocument::createFromString($snapshot, LIBXML_NOERROR, 'UTF-8');
        $scripts = $document->querySelectorAll('script#classic-page-data[type="application/json"]');
        if (count($scripts) !== 1) {
            throw new UnexpectedValueException('На странице Codex не найден однозначный блок данных тарифов.');
        }

        $page = json_decode($scripts->item(0)?->textContent ?? '', true, flags: JSON_THROW_ON_ERROR)['page'] ?? null;
        if (($page['slug'] ?? null) !== 'codex/pricing' || ! is_array($page['sections'] ?? null)) {
            throw new UnexpectedValueException('Изменилась структура страницы тарифов Codex.');
        }

        $records = [];
        foreach ($page['sections'] as $section) {
            $cards = $section['component']['chatGPTPricingCards'] ?? [];
            if (! is_array($cards)) {
                throw new UnexpectedValueException('Изменилась структура карточек Codex.');
            }

            foreach ($cards as $card) {
                [$name, $value] = CodexCard::read($card);
                if (isset($records[$name])) {
                    throw new UnexpectedValueException('Неизвестный или повторяющийся тариф Codex.');
                }
                $records[$name] = $value;
            }
        }

        if (count($records) !== count(CodexPricing::TOKENS) || count(array_unique(array_column($records, 'currency'))) !== 1) {
            throw new UnexpectedValueException('Неполный список тарифов Codex или разные валюты на странице.');
        }

        return $records;
    }
}
