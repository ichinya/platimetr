<?php

declare(strict_types=1);

namespace Tests\Fixtures\Cards;

use App\Domains\Cards\CardProvider;

final class ConflictingCard extends CardProvider
{
    public static function slug(): string
    {
        return 'orbit-pay';
    }
}
