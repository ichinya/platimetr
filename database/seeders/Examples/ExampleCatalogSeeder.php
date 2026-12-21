<?php

declare(strict_types=1);

namespace Database\Seeders\Examples;

use Database\Seeders\ManualServicePricesSeeder;
use Database\Seeders\MerchantSeeder;
use Illuminate\Database\Seeder;

class ExampleCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ExamplePlanSeeder::class,
            PaymentExampleSeeder::class,
            ManualServicePricesSeeder::class,
            MerchantSeeder::class,
        ]);
    }
}
