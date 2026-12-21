<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use Dom\HTMLDocument;
use UnexpectedValueException;

final class AltynArticle
{
    /** @return array{per_payment_usd: int, per_day_usd: ?int, per_month_usd?: null} */
    public static function limits(string $article): array
    {
        $document = HTMLDocument::createFromString($article, LIBXML_NOERROR, 'UTF-8');
        $body = AltynFaq::text($document->body?->textContent ?? '');
        if (! str_contains($body, 'у пластиковой карты такие же, как у виртуальной')) {
            throw new UnexpectedValueException('В статье не подтверждено совпадение лимитов виртуальной и пластиковой карт.');
        }
        foreach ($document->querySelectorAll('script[type="application/ld+json"]') as $script) {
            $data = json_decode($script->textContent ?? '', true, flags: JSON_THROW_ON_ERROR);
            if (($data['@type'] ?? null) !== 'FAQPage' || ! is_array($data['mainEntity'] ?? null)) {
                continue;
            }
            foreach ($data['mainEntity'] as $question) {
                if (($question['name'] ?? null) !== 'Какой лимит у пластиковой карты Алтына?') {
                    continue;
                }
                $answer = $question['acceptedAnswer']['text'] ?? null;
                if (is_string($answer)) {
                    return AltynLimits::parse(AltynFaq::text($answer));
                }
            }
        }

        throw new UnexpectedValueException('Не найдены лимиты в статье Алтына.');
    }
}
