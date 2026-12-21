<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Models\ProductPlan;
use UnexpectedValueException;

final class ManualPlanData
{
    private function __construct(public readonly string $hash, public readonly string $verifiedOn, public readonly ?string $note) {}

    /** @param array<string,mixed> $record */
    public static function fromRecord(array $record, string $name): self
    {
        if (! is_string($record['input_hash'] ?? null) || ! is_string($record['verified_on'] ?? null)
            || (isset($record['note']) && ! is_string($record['note']))) {
            throw new UnexpectedValueException("Проверьте данные ручного тарифа {$name}.");
        }

        return new self($record['input_hash'], $record['verified_on'], $record['note'] ?? null);
    }

    public function skip(?ProductPlan $plan): bool
    {
        return $plan !== null && ($plan->input_hash === null || $plan->input_hash === $this->hash);
    }
}
