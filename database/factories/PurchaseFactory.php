<?php

namespace Database\Factories;

use App\Models\Purchase;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'supplier_id' => Supplier::factory(),
            'user_id' => User::factory(),
            'purchase_number' => fake()->unique()->bothify('PO-########'),
            'purchase_date' => fake()->date(),
            'status' => 'draft',
            'subtotal' => 0,
            'discount_amount' => 0,
            'total_amount' => 0,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
