<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Parsers\ParserRegistry;
use App\Parsers\ParserRunner;
use App\Parsers\Support\ManualPricing;
use App\Parsers\SyncMode;
use Illuminate\Database\Seeder;
use UnexpectedValueException;

class ManualServicePricesSeeder extends Seeder
{
    public function run(ParserRegistry $registry, ParserRunner $runner): void
    {
        foreach ($registry->all() as $parser) {
            if (! $parser instanceof ManualPricing) {
                continue;
            }

            $result = $runner->check($parser, 'schedule', mode: SyncMode::Batched);
            if ($result['error'] !== null || ($result['sync']['error'] ?? true)) {
                throw new UnexpectedValueException($result['error'] ?? $result['sync']['message'] ?? 'Синхронизация не выполнена.');
            }
        }
    }
}
