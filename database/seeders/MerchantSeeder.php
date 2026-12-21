<?php

namespace Database\Seeders;

use App\Domains\Merchants\MerchantSynchronizer;
use Illuminate\Database\Seeder;

class MerchantSeeder extends Seeder
{
    public function run(MerchantSynchronizer $merchants): void
    {
        $merchants->sync();
    }
}
