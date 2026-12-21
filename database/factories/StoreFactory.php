<?php

namespace Database\Factories;

use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company() . ' Store',
            'code' => fake()->unique()->bothify('STORE-######'),
            'address' => fake()->address(),
            'phone' => fake()->numerify('08############'),
            'email' => fake()->unique()->safeEmail(),
            'logo' => null,
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ];
    }
}
