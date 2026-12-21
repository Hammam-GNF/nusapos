<?php

namespace Database\Factories;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $purchasePrice = fake()->numberBetween(1000, 1000000);

        return [
            'category_id' => Category::factory(),
            'brand_id' => Brand::factory(),
            'unit_id' => Unit::factory(),
            'name' => fake()->words(3, true),
            'sku' => fake()->unique()->bothify('SKU-########'),
            'barcode' => fake()->unique()->numerify('############'),
            'description' => fake()->optional()->sentence(),
            'purchase_price' => $purchasePrice,
            'selling_price' => fake()->numberBetween(
                $purchasePrice + 1,
                $purchasePrice * 2
            ),
            'image' => null,
            'is_active' => true,
        ];
    }
}
