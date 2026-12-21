<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use App\Domains\Merchants\OfferType;

final class LachugaCategory
{
    public const array TYPES = [
        'podpiska-na-vash-akkaunt' => OfferType::Own,
        'gotovye-akkaunty-neyrosetey' => OfferType::Account,
    ];

    /**
     * @param  array<string,string>  $services
     * @return array{mixed,OfferType}|null
     */
    public static function resolve(string $type, mixed $title, mixed $category, array $services): ?array
    {
        $fallback = self::TYPES[$type] ?? null;
        if ($type === 'razovye-uslugi' && is_string($title) && OfferType::mentionsKyc($title)) {
            $category = self::verificationService($services, $category, $title);
            $fallback = $category === null ? null : OfferType::Kyc;
        }

        return $fallback === null ? null : [$category, $fallback];
    }

    /** @param array<string, string> $services */
    private static function verificationService(array $services, mixed $category, string $title): ?string
    {
        if (is_string($category) && isset($services[mb_strtolower($category)])) {
            return $services[mb_strtolower($category)];
        }
        foreach ($services as $name) {
            if ($name !== '' && preg_match('/\b'.preg_quote($name, '/').'\b/iu', $title)) {
                return $name;
            }
        }

        return null;
    }
}
