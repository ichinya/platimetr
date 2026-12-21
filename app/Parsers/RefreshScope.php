<?php

declare(strict_types=1);

namespace App\Parsers;

enum RefreshScope
{
    case Full;
    case Local;
}
