<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Cards\CardSynchronizer;
use Illuminate\Database\Seeder;

class CardSeeder extends Seeder
{
    public function run(CardSynchronizer $cards): void
    {
        $cards->sync();
    }
}
