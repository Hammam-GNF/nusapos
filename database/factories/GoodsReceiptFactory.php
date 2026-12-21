<?php

namespace Database\Factories;

use App\Models\GoodsReceipt;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GoodsReceipt>
 */
class GoodsReceiptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_id' => Purchase::factory(),
            'user_id' => User::factory(),
            'receipt_number' => fake()->unique()->bothify('GR-########'),
            'received_date' => fake()->date(),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
