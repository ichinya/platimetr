<?php

declare(strict_types=1);

namespace App\Domains\Services\Data;

use UnexpectedValueException;

final readonly class ManualPlanData
{
    public function __construct(public string $hash, public string $verifiedOn, public ?string $note) {}

    /** @param array<string,mixed> $record */
    public static function fromRecord(array $record, string $name): self
    {
        if (! is_string($record['input_hash'] ?? null) || ! is_string($record['verified_on'] ?? null)
            || (isset($record['note']) && ! is_string($record['note']))) {
            throw new UnexpectedValueException("Проверьте данные ручного тарифа {$name}.");
        }

        return new self($record['input_hash'], $record['verified_on'], $record['note'] ?? null);
    }
}
