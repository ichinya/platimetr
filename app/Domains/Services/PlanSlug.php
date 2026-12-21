<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Domains\Merchants\MerchantService;
use Illuminate\Support\Str;
use UnexpectedValueException;

final class PlanSlug
{
    /** @return array{string, string} */
    public static function slugParts(string $name, string $period): array
    {
        $period = mb_strtolower(trim($period));
        $duration = self::durationSlug($period);
        $title = Str::chopEnd(mb_strtolower(trim($name)), ' ('.$period.')');
        $base = Str::slug(str_replace(['×', '+'], ['x', ' plus '], $title), '-', 'ru') ?: 'plan';
        $base = rtrim(substr($base, 0, 130), '-');
        if ($duration === '' && self::reservedSlug($base)) {
            $base .= '-plan';
        }
        $ending = $duration === '' ? '' : '-'.rtrim(substr($duration, 0, 50), '-');

        return [$base, $ending];
    }

    public static function reservedSlug(string $slug): bool
    {
        return MerchantService::tryFrom($slug) !== null || str_ends_with($slug, '-1m');
    }

    public static function durationSlug(string $period): string
    {
        if (preg_match('/^([1-9]\d{0,3})\s*(мес\.?|месяц(?:а|ев)?|m|год(?:а)?|лет|y)$/uD', $period, $parts)) {
            $months = (int) $parts[1] * (in_array($parts[2], ['год', 'года', 'лет', 'y'], true) ? 12 : 1);

            return match (true) {
                $months === 1 => '',
                $months % 12 === 0 => intdiv($months, 12).'y',
                default => $months.'m',
            };
        }

        return match ($period) {
            'месяц', 'календарный месяц', 'бессрочно' => '',
            'год' => '1y',
            default => Str::slug($period, '-', 'ru'),
        };
    }

    public static function validate(string $termSlug, string $duration, int $months, string $name): string
    {
        $slug = $duration === '' ? $termSlug : Str::chopEnd($termSlug, '-'.$duration);
        if (trim($slug) === '' || self::reservedSlug($termSlug)
            || ($months > 1 && ! str_ends_with($termSlug, '-'.$duration))) {
            throw new UnexpectedValueException("Проверьте слаг тарифа {$name} и срок подписки.");
        }

        return $slug;
    }
}
