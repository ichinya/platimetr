<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use UnexpectedValueException;

final class BolotoButtons
{
    /** @return iterable<string> */
    public static function labels(mixed $buttons): iterable
    {
        $markup = $buttons['reply_markup'] ?? $buttons;
        $rows = $markup['inline_keyboard'] ?? $markup['rows'] ?? $markup;
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new UnexpectedValueException('Ожидается список подписей кнопок или клавиатура Telegram.');
        }
        foreach ($rows as $row) {
            if (is_string($row)) {
                yield $row;

                continue;
            }
            $items = $row['buttons'] ?? $row;
            if (! is_array($items) || ! array_is_list($items)) {
                throw new UnexpectedValueException('Не удалось прочитать ряд кнопок.');
            }
            foreach ($items as $item) {
                if (! is_string($item['text'] ?? null)) {
                    throw new UnexpectedValueException('Отсутствует подпись кнопки.');
                }
                yield $item['text'];
            }
        }
    }
}
