<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

interface HasJsonRequest extends Parser
{
    /** @return array{headers: array<string, string>, body: array<string, string>} */
    public function jsonRequest(): array;
}
