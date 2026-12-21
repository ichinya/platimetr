<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use Dom\HTMLDocument;

final class AltynFeatures
{
    /** @return array{required?: bool, methods?: list<string>} */
    public static function verification(HTMLDocument $document): array
    {
        $verification = [];
        if (str_starts_with(AltynFaq::answer($document, 'verification'), 'Верификация обязательна')) {
            $verification['required'] = true;
        }
        foreach ($document->querySelectorAll('#q-verification-answer li') as $option) {
            $text = AltynFaq::text($option->textContent ?? '');
            if (preg_match('/^через Госуслуги — фотографировать паспорт не нужно[;.]*$/iuD', $text)) {
                $verification['methods'][] = 'Госуслуги';
            }
            if (preg_match('/^по документам — понадобится фото паспорта и селфи[;.]*$/iuD', $text)) {
                $verification['methods'][] = 'фото паспорта и селфи';
            }
        }
        if (isset($verification['methods'])) {
            sort($verification['methods']);
        }

        return $verification;
    }

    /** @return array{billing_path?: string, nfc?: bool, confirmation?: string} */
    public static function cardDetails(HTMLDocument $document): array
    {
        $details = [];
        if (preg_match('/страну и адрес — смотрите в разделе («[^»]{1,40}» → «[^»]{1,40}»)/iu', AltynFaq::answer($document, 'usd-card'), $path)) {
            $details['billing_path'] = $path[1];
        }
        if (str_starts_with(AltynFaq::answer($document, 'apple-google-pay'), 'Да, карту USD можно привязать к NFC')) {
            $details['nfc'] = true;
        }
        if (str_contains(AltynFaq::answer($document, 'payment-confirmation-code'), 'по карте USD приходят не по СМС, а в Telegram')) {
            $details['confirmation'] = 'Telegram';
        }

        return $details;
    }

    /** @return array{methods?: list<string>, own_accounts_only?: bool} */
    public static function funding(HTMLDocument $document): array
    {
        $text = AltynFaq::answer($document, 'top-up');
        $funding = [];
        if (preg_match('/выберите способ: ([^.]+)\./u', $text, $options)) {
            $names = ['переводом из банка по СБП' => 'СБП', 'по банковским реквизитам' => 'Банковские реквизиты', 'в стейблкоинах' => 'Стейблкоины'];
            foreach (preg_split('/, | или | и /u', $options[1]) as $method) {
                if (isset($names[$method])) {
                    $funding['methods'][] = $names[$method];
                }
            }
        }
        if (str_contains($text, 'только с банковских счетов, открытых на ваше имя')) {
            $funding['own_accounts_only'] = true;
        }

        return $funding;
    }
}
