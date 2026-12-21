<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use Illuminate\Support\Str;
use UnexpectedValueException;

final class BolotoSlug
{
    private const array LEGACY_SLUG_WORDS = [
        'chatgpt' => 'чатгпт', 'suno' => 'суно', 'gemini' => 'джемини', 'claude' => 'клод',
        'grok' => 'грок', 'cursor' => 'курсор', 'perplexity' => 'перплексити', 'opencode' => 'опенкод',
        'muse' => 'мьюз', 'kimi' => 'кими', 'codex' => 'кодекс', 'pro' => 'про', 'plus' => 'плюс',
        'max' => 'макс', 'go' => 'го', 'premium' => 'премиум', 'ultra' => 'ультра', 'trial' => 'триал',
        'super' => 'супер', 'premier' => 'премьер', 'platinum' => 'платинум', 'business' => 'бизнес',
        'invite' => 'инвайт',
    ];

    public static function offerSlug(string $category, string $title): string
    {
        return Str::slug(self::offerName($category, $title), '-', 'ru');
    }

    public static function legacyOfferSlug(string $category, string $title): string
    {
        $localized = preg_replace_callback('/[a-z]+/', static fn (array $word): string => self::LEGACY_SLUG_WORDS[$word[0]] ?? $word[0], self::offerName($category, $title)) ?? throw new UnexpectedValueException('Некорректное название предложения.');

        return trim(preg_replace('/[^\p{L}\d]+/u', '-', $localized) ?? '', '-');
    }

    private static function offerName(string $category, string $title): string
    {
        $name = mb_strtolower($title);
        if (! str_contains($name, strtolower($category))) {
            $name = strtolower($category).' '.$name;
        }

        return match ($name) {
            'chatgpt pro 100/x10' => 'chatgpt pro 100',
            'chatgpt pro 200/x20' => 'chatgpt pro',
            'chatgpt pro 500/x50' => 'chatgpt pro 500',
            default => $name,
        };
    }
}
