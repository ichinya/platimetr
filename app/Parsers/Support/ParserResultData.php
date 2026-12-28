<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Domains\Services\Data\PlanData;
use App\Domains\SnapshotData;
use UnexpectedValueException;

/**
 * @template-covariant T of array<array-key,array<string,mixed>|PlanData>
 *
 * @implements SnapshotData<T>
 */
final readonly class ParserResultData implements SnapshotData
{
    /** @param T $records */
    public function __construct(public array $records, public ?string $snapshotOn = null)
    {
        if ($records === []) {
            throw new UnexpectedValueException('Парсер вернул пустой набор данных.');
        }
    }

    /** @return T */
    public function toRecords(): array
    {
        return $this->records;
    }
}
