<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use UnexpectedValueException;

final class AltynComparison
{
    /**
     * @param  array<string,array<string,mixed>>  $records
     * @param  array<string,array<string,mixed>>  $mirror
     */
    public static function verify(array $records, array $mirror): void
    {
        $differences = [];
        foreach (array_keys($records + $mirror) as $group) {
            $primary = $records[$group] ?? [];
            $secondary = $mirror[$group] ?? [];
            foreach (array_keys($primary + $secondary) as $field) {
                $first = $primary[$field] ?? null;
                $second = $secondary[$field] ?? null;
                if ($first !== $second) {
                    $label = match ($group.'.'.$field) {
                        'issue.kopecks' => 'Выпуск',
                        'maintenance.kopecks' => 'Обслуживание',
                        'purchase.bps' => 'Покупка',
                        'topup.bps' => 'Пополнение',
                        'withdrawal.bps' => 'Вывод себе',
                        'transfer.bps' => 'Перевод другому человеку',
                        'stablecoin_withdrawal.bps' => 'Вывод в стейблкоинах',
                        'limits.per_payment_usd' => 'Лимит на операцию',
                        'limits.per_day_usd' => 'Лимит в сутки',
                        'card.country' => 'Страна выпуска',
                        'card.issuer' => 'Эмитент карты USD',
                        'rub_card.issuer' => 'Эмитент карты RUB',
                        'rub_card.network' => 'Платёжная система карты RUB',
                        'verification.required' => 'Обязательная верификация',
                        'verification.methods' => 'Способы подтверждения личности',
                        default => $group.'.'.$field,
                    };
                    $differences[] = $label.' — '.self::display($field, $first).' / '.self::display($field, $second);
                }
            }
        }
        if ($differences !== []) {
            throw new UnexpectedValueException('Расхождение условий altyn.one / altyn.in. '.implode('. ', $differences).'. Новые условия не опубликованы.');
        }
    }

    private static function display(string $field, mixed $value): string
    {
        if ($value === null) {
            return $field === 'per_day_usd' ? 'без ограничений' : 'нет данных';
        }

        if (! is_int($value) && ! is_float($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        return match ($field) {
            'kopecks' => number_format($value / 100, 2, ',', ' ').' ₽',
            'bps', 'min_bps', 'max_bps', 'average_min_bps', 'average_max_bps' => number_format($value / 100, 2, ',', ' ').'%',
            'per_payment_usd', 'per_day_usd' => number_format($value, 0, ',', ' ').' USD',
            default => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        };
    }
}
