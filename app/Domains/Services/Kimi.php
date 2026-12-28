<?php

declare(strict_types=1);

namespace App\Domains\Services;

final class Kimi
{
    public const array LEGACY_NAMES = [
        'Plus' => 'MODERATO',
        'Pro' => 'ALLEGRETTO',
        'Max' => 'ALLEGRO',
        'Ultra' => 'VIVACE',
    ];

    /** @param array<string,string> $aliases */
    public static function forAccountOffer(string $title, array $aliases = self::LEGACY_NAMES): ?string
    {
        $label = self::offerLabel($title);

        return $label === null ? null : self::planName(explode(' ', $label, 2)[0], $aliases);
    }

    /** @param array<string,string> $aliases */
    public static function forOffer(string $title, array $aliases): ?string
    {
        $label = self::offerLabel($title);

        return $label === null ? null : self::planName($label, $aliases);
    }

    private static function offerLabel(string $title): ?string
    {
        if (! preg_match('~^Kimi\s+(.+)$~i', $title, $match)) {
            return null;
        }

        return strtoupper(preg_replace('~\s*/\s*~', '/', $match[1]));
    }

    /** @param array<string,string> $aliases */
    private static function planName(string $label, array $aliases): ?string
    {
        foreach ($aliases as $current => $legacy) {
            $legacy = strtoupper($legacy);
            $name = strtoupper($current);
            if (in_array($label, [$name, $legacy, $legacy.'/'.$name, $name.'/'.$legacy], true)) {
                return $current;
            }
        }

        return null;
    }
}
