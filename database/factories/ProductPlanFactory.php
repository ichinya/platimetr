<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductPlan> */
class ProductPlanFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'source_id' => Source::factory(),
            'name' => fake()->unique()->word(),
            'price_cents' => fake()->numberBetween(100, 100_000),
            'period' => 'месяц',
            'is_published' => true,
        ];
    }
}
