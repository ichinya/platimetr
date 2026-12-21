<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Parsers\Merchants\LachugaStore;
use Illuminate\Support\Str;

/**
 * @phpstan-import-type Offer from MerchantContract
 * @phpstan-import-type Variant from Providers\Lachuga
 */
final class LachugaOffers
{
    /** @var array<string, array{0: string, 1: string, 2: string, 3?: string}> */
    private const array PLANS = [
        'chat-gpt-plus-cdk' => ['chatgpt', '/^chatgpt go\b/i', 'Go', 'chatgpt-go'],
        'chatgpt-plus-na-vash-akkaunt' => ['chatgpt', '/^chatgpt plus\b/i', 'Plus', 'chatgpt-plus'],
        'chatgpt-pro-5x' => ['chatgpt', '/^chatgpt pro\b.*\b100\b/i', 'Pro 100', 'chatgpt-pro-100'],
        'chatgpt-pro-20x' => ['chatgpt', '/^chatgpt pro\b.*\b200\b/i', 'Pro 200', 'chatgpt-pro'],
        'chatgpt-pro-25x-500-1-mesyac' => ['chatgpt', '/^chatgpt pro\b.*\b500\b/i', 'Pro 500', 'chatgpt-pro-500'],
        'claude-pro-1-mesyac' => ['claude', '/^claude pro\b/i', 'Pro', 'claude-pro'],
        'claude-max-5x-1-mesyac' => ['claude', '/^claude max 5[x×]/iu', 'Max', 'claude-max-5x'],
        'gemini-ultra-5x-na-1-mesyac' => ['gemini', '/^gemini ultra 5[x×] на 1 месяц$/iu', 'Ultra 5x'],
        'gemini-ultra-20x-na-1-mesyac' => ['gemini', '/^gemini ultra 20[x×] на 1 месяц$/iu', 'Ultra 20x'],
        'kling-standart-1-mesyac' => ['kling', '/^kling standard 1 месяц$/iu', 'Standard'],
        'kling-pro-1-mesyac' => ['kling', '/^kling pro 1 месяц$/iu', 'Pro'],
        'kling-ultra-1-mesyac' => ['kling', '/^kling ultra 1 месяц$/iu', 'Ultra'],
        'runaway-standart-1-mesyac' => ['runway', '/^runway standard 1 месяц$/iu', 'Standard'],
        'runaway-pro-1-mesyac' => ['runway', '/^runway pro 1 месяц$/iu', 'Pro'],
        'runaway-max-1-mesyac' => ['runway', '/^runway max 1 месяц$/iu', 'Max'],
    ];

    /**
     * @param  Variant  $item
     * @return Offer
     */
    public static function offer(array $item): array
    {
        $slug = $item['sourceSlug'];
        $service = Str::slug($item['category']);
        $type = OfferType::from($item['access']);
        if ($type === OfferType::Account && ! isset($item['kycIncluded'])) {
            $type = OfferType::classify($item['title'], $type);
        }
        $item['access'] = $type->value;
        $item['kycIncluded'] ??= $type->includesKyc($item['title']);
        $mapping = self::PLANS[$slug] ?? null;
        $plan = null;
        if ($mapping && $mapping[0] === $service && $type === OfferType::Own && $item['days'] === 30
            && preg_match($mapping[1], $item['title'])) {
            $plan = $mapping[2];
            $slug = $mapping[3] ?? $slug;
        }

        if ($item['available'] && $item['priceKop'] === null) {
            throw new \UnexpectedValueException('У доступного предложения нет цены.');
        }

        return $item + [
            'slug' => $slug, 'service' => $service, 'plan' => $plan,
            'label' => $plan === null ? $item['title'] : $item['category'].' '.match ([$service, $plan]) {
                ['claude', 'Max'] => 'Max 5×',default => $plan
            },
            'source' => LachugaStore::SOURCE.'/'.$item['sourceSlug'].'?variant='.$item['variant'],
            'format' => $type->label(),
            'warning' => match ($item['requirement']) {
                'session' => 'Для активации магазин запрашивает данные сессии. Их передача может дать третьим лицам доступ к аккаунту.',
                'login' => 'По условиям магазина оператору может потребоваться вход в ваш аккаунт.',
                default => null,
            },
            'quote' => $item['available'] ? ['sbp' => $item['priceKop'], 'crypto' => $item['cryptoKop']] : null,
        ];
    }
}
