<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use Illuminate\Support\Str;

final class BolotoSlug
{
    public static function offerSlug(string $category, string $title): string
    {
        return Str::slug(self::offerName($category, $title), '-', 'ru');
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
