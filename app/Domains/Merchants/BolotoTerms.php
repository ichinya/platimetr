<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

final class BolotoTerms
{
    private const array PLANS = [
        'chatgpt' => [
            'ChatGPT Plus' => 'Plus', 'ChatGPT Go' => 'Go', 'ChatGPT Pro 100/X10' => 'Pro 100',
            'ChatGPT Pro 200/X20' => 'Pro 200', 'ChatGPT Pro 500/X50' => 'Pro 500',
        ],
        'suno' => ['Suno Pro' => 'Pro', 'Suno Premier' => 'Premier', 'Suno Platinum' => 'Platinum'],
        'claude' => ['Claude Pro' => 'Pro', 'Claude Max 5x' => 'Max', 'Claude Max 20x' => 'Ultra'],
        'gemini' => ['Gemini Pro' => 'Pro', 'Gemini Plus' => 'Plus'],
        'grok' => ['Grok Plus' => 'Plus', 'Grok Premium' => 'Premium', 'Grok Super' => 'Super', 'Grok Ultra' => 'Ultra'],
        'cursor' => ['Cursor Plus' => 'Plus', 'Cursor Premium' => 'Premium', 'Cursor Super' => 'Super', 'Cursor Ultra' => 'Ultra'],
        'kimi' => ['Kimi Plus' => 'Plus', 'Kimi Pro' => 'Pro', 'Kimi Max' => 'Max', 'Kimi Ultra' => 'Ultra'],
        'opencode' => ['OpenCode Go' => 'Go', 'OpenCode Go Plus' => 'Go Plus'],
        'perplexity' => ['Perplexity Pro' => 'Pro', 'Perplexity Max' => 'Max'],
    ];

    /** @return array{string, ?int} */
    private static function splitTerm(string $title): array
    {
        if (! preg_match('/^(.+?)\s+(?:на\s+)?(?:(\d+)\s*(мес(?:яц(?:а|ев)?)?\.?|год(?:а)?|лет)|((?:полтора|1[.,]5)\s+года|год))$/iuD', $title, $parts)) {
            return [$title, null];
        }
        if (isset($parts[4])) {
            return [$parts[1], mb_strtolower($parts[4]) === 'год' ? 12 : 18];
        }

        $months = (int) $parts[2] * (str_starts_with(mb_strtolower($parts[3]), 'мес') ? 1 : 12);

        return $months > 0 ? [$parts[1], $months] : [$title, null];
    }

    /** @return array{string,?int,?string,OfferType,bool} */
    public static function resolve(string $service, string $title): array
    {
        $pro = $service === 'chatgpt' && $title === BolotoQuote::RECEIPT['title'];
        [$base, $months] = self::splitTerm($title);
        $knownOwn = ($service === 'gemini' && $base === BolotoQuote::CHECKOUT['title']) || $pro;
        $type = OfferType::classify($title, $knownOwn ? OfferType::Own : OfferType::Unknown);
        $plan = in_array($type, [OfferType::Own, OfferType::Unknown], true)
            ? (self::PLANS[$service][$base] ?? null) : null;
        $months = $plan === null ? null : ($months ?? ($knownOwn ? 1 : null));

        return [$base, $months, $plan, $type, $knownOwn];
    }
}
