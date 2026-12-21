<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

interface HasHtmlFallback extends Parser
{
    public function fallbackUrl(): string;

    /** @return array<string, array<string, mixed>> */
    public function parseFallback(string $html): array;
}
