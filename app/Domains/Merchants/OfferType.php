<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Domains\Services\Kimi;

enum OfferType: string
{
    case Own = 'own';
    case Account = 'account';
    case AccountWithSubscription = 'account-subscription';
    case Kyc = 'kyc';
    case Invite = 'invite';
    case Other = 'other';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Own => 'Подписка на свой аккаунт',
            self::Account => 'Только аккаунт',
            self::AccountWithSubscription => 'Готовый аккаунт с подпиской',
            self::Kyc => 'Прохождение KYC',
            self::Invite => 'Приглашение в команду',
            self::Other => 'Другая услуга',
            self::Unknown => 'Формат не уточнён',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Own => 'Подписку активируют в вашем текущем профиле.',
            self::Account => 'Продавец выдаёт отдельный аккаунт. Платная подписка в предложении не указана.',
            self::AccountWithSubscription => 'В цену входит отдельный аккаунт с активной подпиской. На ваш текущий профиль она не переносится.',
            self::Kyc => 'Разовая услуга проверки личности. В цену не входит покупка аккаунта или подписки.',
            self::Invite => 'Вы получаете место в рабочем пространстве. Владелец команды управляет доступом.',
            self::Other => 'Отдельная услуга без подписки. Уточните условия у продавца.',
            self::Unknown => 'По названию товара нельзя определить, на каком аккаунте будет доступна подписка.',
        };
    }

    public static function classify(string $title, self $fallback = self::Unknown, string $summary = ''): self
    {
        if ($fallback === self::Kyc) {
            return self::Kyc;
        }
        if (preg_match('/\binvite\b|приглашени|место в команде/iu', $title)) {
            return self::Invite;
        }
        if (preg_match('/номер (?:телефона|для)|\bphone number\b/iu', $title)) {
            return self::Other;
        }

        $own = preg_match('/на (?:ваш |свой )?аккаунт\b/iu', $title);
        $account = $fallback === self::Account || (! $own && preg_match('/\b(?:acc|account|аккаунт(?:ом)?)\b/iu', $title));
        if (self::mentionsKyc($title) && (! $account || preg_match('/^(?:kyc|верификация)|для аккаунта/iu', $title))) {
            return self::Kyc;
        }
        if ($account) {
            if (preg_match('/без подписки|без тарифа/iu', $title.' '.$summary)) {
                return self::Account;
            }
            $includesPlan = preg_match('/\b(?:pro|plus|max|super|premium|ultra)\b/iu', $title)
                || Kimi::forOffer($title, withDetails: true) !== null
                || preg_match('/подписка с аккаунтом|\+\s*подписк|с (?:активной )?подписк|с тарифом|подписка (?:включена|активна)/iu', $title.' '.$summary);

            return match ((bool) $includesPlan) {
                true => self::AccountWithSubscription,
                false => self::Account,
            };
        }

        return $own ? self::Own : $fallback;
    }

    public static function mentionsKyc(string $text): bool
    {
        return (bool) preg_match('/\bkyc\b|верификаци|проверка личности/iu', $text);
    }

    public function includesKyc(string $text): bool
    {
        return in_array($this, [self::Account, self::AccountWithSubscription], true)
            && ! preg_match('/без (?:kyc|верификации)/iu', $text)
            && (bool) preg_match('/(?:\b[си] |\+\s*)(?:пройденной )?(?:kyc\b|верификацией)|(?:kyc|верификация) (?:пройден[ао]?|включен[ао]?)|верифицированный аккаунт/iu', $text);
    }
}
