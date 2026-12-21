<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use App\Domains\Merchants\OfferType;
use UnexpectedValueException;

final class LachugaVariant
{
    /**
     * @param  array<string,mixed>  $card
     * @param  list<mixed>  $variants
     * @return iterable<string,array<string,mixed>>
     */
    public static function records(array $card, array $variants, string $slug, string $title, string $category, OfferType $fallback): iterable
    {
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
            if (! is_string($id) || ! preg_match('/^[a-z0-9-]+$/D', $id)) {
                throw new UnexpectedValueException("Проверьте срок, наличие и цены Лачуги для {$slug}.");
            }
            [$available,$price,$crypto,$days] = LachugaPrice::read($variant, $slug);
            yield $id => [
                'category' => trim($category), 'title' => trim($title), 'sourceSlug' => $slug,
                'variant' => $id, 'days' => $access === OfferType::Kyc ? null : $days,
                'access' => $access->value, 'kycIncluded' => $access->includesKyc($title.' '.$summary),
                'available' => $available,
                'priceKop' => $price, 'cryptoKop' => $crypto,
                'requirement' => $requirement,
            ];
        }
    }
}
