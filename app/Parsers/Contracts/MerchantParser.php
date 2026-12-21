<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

interface MerchantParser extends Parser
{
    public function shouldSync(string $origin, ?string $sourceUrl): bool;
}
