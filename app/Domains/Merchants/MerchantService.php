<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

enum MerchantService: string
{
    case Account = 'account';
    case Kyc = 'kyc';
    case VerifiedAccount = 'account-kyc';

    /** @param  array{access: string, kycIncluded: bool,...}  $offer */
    public static function forOffer(array $offer): ?self
    {
        return match (OfferType::from($offer['access'])) {
            OfferType::Account => $offer['kycIncluded'] ? self::VerifiedAccount : self::Account,
            OfferType::Kyc => self::Kyc,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Account => 'Покупка аккаунта',
            self::Kyc => 'Прохождение KYC',
            self::VerifiedAccount => 'Аккаунт + KYC',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Account => 'Готовый аккаунт без подписки. Проверка личности в стоимость не входит.',
            self::Kyc => 'Разовая проверка личности для вашего аккаунта.',
            self::VerifiedAccount => 'Готовый аккаунт с пройденной проверкой личности, без подписки.',
        };
    }
}
