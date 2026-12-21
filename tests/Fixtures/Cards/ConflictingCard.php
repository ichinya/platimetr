<?php

declare(strict_types=1);

namespace Tests\Fixtures\Cards;

use Tests\Fixtures\Cards\Providers\OrbitPay;

final class ConflictingCard extends OrbitPay
{
    public static function slug(): string
    {
        return 'orbit-pay';
    }
}
