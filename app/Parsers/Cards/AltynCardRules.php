<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use App\Parsers\Contracts\Parser;
use Dom\HTMLDocument;
use UnexpectedValueException;

final class AltynCardRules implements Parser
{
    public const string ACCEPT = 'text/html';

    public const string SOURCE = 'https://altyn.one/service-rules.html';

    public const string KEY = 'altyn.card-rules';

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return 'Алтын · правила карты и подписок';
    }

    public function productSlug(): string
    {
        return 'altyn';
    }

    public function sourceUrl(): string
    {
        return self::SOURCE;
    }

    /** @return array<string, array<string, bool|string>> */
    public function parse(string $snapshot): array
    {
        $document = HTMLDocument::createFromString($snapshot, LIBXML_NOERROR, 'UTF-8');
        $lines = [];
        foreach ($document->querySelectorAll('body p, body h1, body h2, body h3') as $line) {
            $lines[] = $line->textContent;
        }
        $text = trim(preg_replace('/[\s\p{Z}]+/u', ' ', implode(' ', $lines)));
        $heading = 'ОСОБЕННОСТИ ВЫПУСКА И ИСПОЛЬЗОВАНИЯ МЕЖДУНАРОДНЫХ ПЛАТЕЖНЫХ КАРТ';
        if (substr_count($text, $heading) !== 1) {
            throw new UnexpectedValueException('В правилах Алтына не найдено однозначное приложение о международных картах.');
        }
        $appendix = explode($heading, $text, 2)[1];
        $appendix = preg_split('/Приложение № ?2 к Правилам/u', $appendix, 2)[0];

        $reissue = $this->clause($appendix, '4.3', '5.');
        $limits = $this->clause($appendix, '5.1', '5.2.');
        $rate = $this->clause($appendix, '8.4', '9.');
        $subscriptions = $this->clause($appendix, '9.2', '9.3.');

        if (! preg_match('/(?<!не )оплачивается отдельно, если иное не предусмотрено тарифами/u', $reissue)) {
            throw new UnexpectedValueException('Изменились условия перевыпуска карты Алтына (п. 4.3).');
        }
        if (! preg_match('/Эмитент вправе изменять (?:условия использования Карты, включая )?лимиты/u', $limits)) {
            throw new UnexpectedValueException('Проверьте условия изменения лимитов Алтына (п. 5.1).');
        }
        if (! preg_match('/[CС]ервис устанавливает курс конвертации \(RUB- ?USD\)/u', $rate)
            || ! str_contains($rate, 'в личном кабинете')) {
            throw new UnexpectedValueException('Проверьте порядок определения курса Алтына (п. 8.4).');
        }

        if (preg_match_all('/Подписки с бесплатным периодом и операции на нулевую сумму Картой (не активируются|активируются|разрешены)[.:]/u', $subscriptions, $matches) !== 1) {
            throw new UnexpectedValueException('В п. 9.2 изменились условия пробного периода или нулевой авторизации. Проверьте правила Алтына.');
        }
        $allowed = $matches[1][0] !== 'не активируются';

        return [
            'reissue' => ['paid_unless_included' => true],
            'limits' => ['issuer_can_change' => true],
            'exchange' => ['rub_usd_set_by_service' => true],
            'subscriptions' => ['free_trial' => $allowed, 'zero_authorization' => $allowed],
            'appendix' => ['fingerprint' => hash('sha256', trim($appendix))],
        ];
    }

    private function clause(string $text, string $number, string $next): string
    {
        if (! preg_match('/(?:^| )'.preg_quote($number, '/').'\. (.+?) '.preg_quote($next, '/').' /u', $text, $match)) {
            throw new UnexpectedValueException('В приложении к правилам Алтына не найден пункт '.$number.'. Проверьте редакцию документа.');
        }

        return $match[1];
    }
}
