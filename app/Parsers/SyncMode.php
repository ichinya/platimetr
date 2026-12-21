<?php

declare(strict_types=1);

namespace App\Parsers;

enum SyncMode
{
    case Immediate;
    case Batched;
}
