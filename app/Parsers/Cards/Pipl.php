<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use App\Domains\SnapshotData;
use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\Support\CardTerms;
use App\Parsers\Support\ParserResultData;
use Dom\Element;
use Dom\HTMLDocument;
use UnexpectedValueException;

/** @implements HasPricingReference<array<string,mixed>,array<string,mixed>> */
final class Pipl extends CardTerms implements HasPricingReference
{
    public const string ACCEPT = 'text/html';

    public const string KEY = 'pipl.card-terms';

    public const string SOURCE = 'https://pipl.io/bank-cards/';

    private const string INFO = '/modules/mastercard/action.php?show=card_bins_text&id=120';

    public const string REFERENCE = 'https://pipl.io'.self::INFO;

    public const string REFERENCE_ACCEPT = 'text/html';

    public function name(): string
    {
        return 'Пипл · универсальная виртуальная Visa';
    }

    public function referenceUrl(): string
    {
        return self::REFERENCE;
    }

    /** @return ParserResultData<array<string,array<string,mixed>>> */
    public function parse(string $snapshot): ParserResultData
    {
        $document = HTMLDocument::createFromString($snapshot, LIBXML_NOERROR, 'UTF-8');
        $form = self::one($document, '#frmMastercardOrder');
        self::one($form, 'input[name="bin_category"][value="UNIVERSAL"][checked]');
        $group = self::one($form, '[data-cardbincategory="UNIVERSAL"]');
        $selector = 'input[data-ps="VISASG"][data-physical="0"][data-cy="USD"][checked]';
        $card = self::one($group, $selector);
        self::one($group, 'label:has('.$selector.') + img[data-src="'.self::INFO.'"]');
        $minimum = $card->getAttribute('data-mindeposit') ?? '';
        $faq = self::one($document, 'ol.faq11');
        $text = self::text($faq);
        $row = self::universalFees($faq);
        $validity = self::text(self::one($document, 'li:has(> #faq17)'));
        if (! preg_match('/Какой срок действия выпущенной карты\? *Каждая карта действительна ([1-9]\d?) (?:год|года|лет)\./u', $validity, $years)) {
            throw new UnexpectedValueException('Проверьте срок действия виртуальных карт Пипл.');
        }
        $topup = self::amount($text, '/Пополнение [—–-] от ([\d.,]+) *% \(в зависимости от метода оплаты\)/u');
        if ($topup >= 10_000) {
            throw new UnexpectedValueException('Проверьте ставку пополнения Пипл.');
        }
        $limits = [
            'operation_cents' => self::positiveAmount($text, '/Максимальная сумма одной транзакции [—–-] ([\d ]+?) *\$/u'),
            'day_cents' => self::positiveAmount($text, '/Дневной лимит [—–-] ([\d ]+?) *\$/u'),
            'lifetime_cents' => self::positiveAmount($text, '/за весь срок действия карты можно потратить до ([\d ]+?) *\$/iu'),
            'first_deposit_cents' => self::positiveAmount($minimum, '/^([\d.,]+)$/D'),
            'usdt_minimum_cents' => self::positiveAmount($text, '/Для последующих пополнений [—–-] минимум ([\d.,]+) *\$ \(при использовании USDT\)/u'),
        ];
        if ($limits['operation_cents'] > $limits['day_cents'] || $limits['day_cents'] > $limits['lifetime_cents']) {
            throw new UnexpectedValueException('Проверьте лимиты по виртуальной карте Пипл.');
        }

        $verification = self::verification($document);

        return new ParserResultData([
            'issue' => [
                ...($verification !== null ? ['verification_required' => $verification] : []),
                'months' => (int) $years[1] * 12,
                'rub_kop' => self::positiveAmount(self::text(self::one($form, 'li:has(#price_rub_open)')), '/^Стоимость карты: *([\d .,]+?) *₽$/uD'),
                'usdt_hundredths' => self::positiveAmount(self::text(self::one($form, '#price_usdt_open')), '/^([\d.,]+)$/D'),
                'usd_cents' => self::positiveAmount($text, '/Стоимость выпуска карты [—–-] ([\d.,]+) *\$/u'),
            ],
            'fees' => [
                'maintenance_cents' => self::amount($text, '/Ежемесячная плата за обслуживание карты [—–-] ([\d.,]+) *\$/u'),
                'purchase_from_cents' => $row['purchase'],
                'decline_from_cents' => $row['decline'],
                'topup_from_bps' => $topup,
            ],
            'limits' => $limits,
        ]);
    }

    private static function verification(HTMLDocument $document): ?bool
    {
        $faq = $document->querySelector('li:has(> #faq15)');
        $question = $faq?->querySelector('label');
        $answer = $faq?->querySelector('[itemprop="acceptedAnswer"]');
        if (! $question || ! $answer || ! str_contains(self::text($question), 'процедуру KYC')) {
            return null;
        }

        $text = self::text($answer);

        return match (true) {
            str_starts_with($text, 'Да, KYC необходимо проходить') => true,
            str_starts_with($text, 'Нет, KYC не требуется') => false,
            default => null,
        };
    }

    /** @return array{purchase:int,decline:int} */
    private static function universalFees(Element $faq): array
    {
        $headers = self::text(self::one($faq, 'table thead'));
        if (! preg_match('/успешную операцию\s*Комиссия за отклонённую операцию/u', $headers)) {
            throw new UnexpectedValueException('Изменились колонки комиссий Пипл.');
        }
        $rows = [];
        /** @var Element $row */
        foreach ($faq->querySelectorAll('tbody tr') as $row) {
            if (self::text(self::one($row, 'td:first-child')) !== 'Универсальные карты') {
                continue;
            }
            $rows[] = $row;
        }
        if (count($rows) !== 1 || $rows[0]->querySelectorAll('td')->length !== 3) {
            throw new UnexpectedValueException('Не удалось определить комиссии универсальной карты Пипл.');
        }

        return [
            'purchase' => self::amount(self::text(self::one($rows[0], 'td:nth-child(2)')), '/^от \$ *([\d.,]+)$/uD'),
            'decline' => self::amount(self::text(self::one($rows[0], 'td:nth-child(3)')), '/^от \$ *([\d.,]+)$/uD'),
        ];
    }

    public function applyReference(SnapshotData $result, string $reference): ParserResultData
    {
        $records = $result->toRecords();
        $document = HTMLDocument::createFromString($reference, LIBXML_NOERROR, 'UTF-8');
        $box = self::one($document, '.mw640');
        $text = self::text($box);
        if (self::text(self::one($box, '.h2')) !== 'SG | USD'
            || ! preg_match('/(?:Поддерживается привязка к:|Поддерживаемые кошельки)\s*🍎?\s*Apple Pay\.?\s*🤖?\s*Google Pay\b/u', $text)
            || ! preg_match('/(?:Карта не предназначена для использования в следующих странах:|Где действуют ограничения на оплату)\s+([\p{L} ,\-]+)\./u', $text, $countries)) {
            throw new UnexpectedValueException('Проверьте регион, кошельки и ограничения универсальной Visa Пипл.');
        }
        $records['rules'] = [
            'wallets' => true,
            'restricted_countries' => preg_split('/,\s*| и /u', trim($countries[1]), flags: PREG_SPLIT_NO_EMPTY),
        ];
        if (str_contains($text, 'При выпуске и последующих пополнениях минимальная сумма')) {
            $records['rules']['minimum_cents'] = self::positiveAmount($text, '/При выпуске и последующих пополнениях минимальная сумма — ([\d.,]+) *\$/u');
        }

        return new ParserResultData($records);
    }
}
