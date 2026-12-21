<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use Dom\Element;
use Dom\HTMLDocument;
use UnexpectedValueException;

final class AltynFaq
{
    public static function answer(HTMLDocument $document, string $key): string
    {
        return self::text($document->querySelector('#q-'.$key.'-answer')?->textContent ?? '');
    }

    /** @return array<string, string> */
    public static function rows(HTMLDocument $document, string $section): array
    {
        $rows = [];
        /** @var Element $row */
        foreach ($document->querySelectorAll('#'.$section.' table tr') as $row) {
            $label = self::text($row->querySelector('th')?->textContent ?? '');
            $value = self::text($row->querySelector('td')?->textContent ?? '');
            if ($label === '' || $value === '' || isset($rows[$label])) {
                throw new UnexpectedValueException('В таблице Алтына пропущено или продублировано условие.');
            }
            $rows[$label] = $value;
        }

        return $rows;
    }

    public static function text(string $value): string
    {
        return trim(preg_replace('/[\s\p{Z}]+/u', ' ', $value));
    }

    /**
     * @param  array<array-key,mixed>  $questions
     * @param  array<string,string>  $answers
     * @return array<string,string>
     */
    public static function answers(array $questions, array $answers): array
    {
        foreach ($questions as $question) {
            $name = $question['name'] ?? null;
            if (! in_array($name, ['Какие лимиты по карте?', 'По какому курсу списываются деньги?', 'Это безопасно?'], true)) {
                continue;
            }
            if (isset($answers[$name]) || ! is_string($question['acceptedAnswer']['text'] ?? null)) {
                throw new UnexpectedValueException('Неоднозначный ответ на странице карты Алтына.');
            }
            $answers[$name] = self::text($question['acceptedAnswer']['text']);
        }

        return $answers;
    }
}
