<?php

declare(strict_types=1);

namespace App\Domains\Services;

use Illuminate\Support\Str;

final class Kimi
{
    public const array LEGACY_NAMES = [
        'Plus' => 'MODERATO',
        'Pro' => 'ALLEGRETTO',
        'Max' => 'ALLEGRO',
        'Ultra' => 'VIVACE',
    ];

    public static function forOffer(string $title, bool $withDetails = false): ?string
    {
        if (! preg_match('~^Kimi\s+(.+)$~i', $title, $match)) {
            return null;
        }

        $label = strtoupper(preg_replace('~\s*/\s*~', '/', $match[1]));
        if ($withDetails) {
            $label = explode(' ', $label, 2)[0];
        }

        foreach (self::LEGACY_NAMES as $current => $legacy) {
            $name = strtoupper($current);
            if (in_array($label, [$name, $legacy, $legacy.'/'.$name, $name.'/'.$legacy], true)) {
                return $current;
            }
        }

        return null;
    }

    public static function legacyName(string $name): ?string
    {
        return self::LEGACY_NAMES[Str::chopEnd($name, ' (год)')] ?? null;
    }
}
