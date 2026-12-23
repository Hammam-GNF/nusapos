<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    /**
     * Seed the application's payment methods.
     */
    public function run(): void
    {
        PaymentMethod::firstOrCreate(
            ['code' => 'cash'],
            [
                'name' => 'Cash',
                'is_active' => true,
            ],
        );
    }
}
