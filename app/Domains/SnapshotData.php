<?php

declare(strict_types=1);

namespace App\Domains;

/** @template-covariant T of array<array-key,mixed> */
interface SnapshotData
{
    /** @return T */
    public function toRecords(): array;
}
