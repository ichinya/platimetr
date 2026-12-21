<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domains\Merchants\MerchantService;
use App\Domains\Merchants\OfferType;
use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Test;

final class OfferTypeTest
{
    /** @return array<string,array{string,OfferType,?MerchantService}> */
    public static function offers(): array
    {
        return [
            'subscription' => ['Claude Pro на свой аккаунт', OfferType::Own, null],
            'account' => ['Готовый аккаунт без KYC', OfferType::Account, MerchantService::Account],
            'verified account' => ['Готовый аккаунт с KYC', OfferType::Account, MerchantService::VerifiedAccount],
            'verification' => ['KYC для аккаунта', OfferType::Kyc, MerchantService::Kyc],
            'legacy Kimi plan' => ['Kimi MODERATO с аккаунтом', OfferType::AccountWithSubscription, null],
            'team invite' => ['ChatGPT Business Invite', OfferType::Invite, null],
        ];
    }

    #[Test]
    #[DataProvider('offers')]
    public function test_only_standalone_services_are_grouped_as_services(string $title, OfferType $expected, ?MerchantService $service): void
    {
        $type = OfferType::classify($title);
        Assert::same($type, $expected);
        Assert::same(MerchantService::forOffer([
            'access' => $type->value,
            'kycIncluded' => $type->includesKyc($title),
        ]), $service);
    }
}
