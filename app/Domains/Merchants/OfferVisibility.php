<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

enum OfferVisibility
{
    case Available;
    case AllPublished;
}
