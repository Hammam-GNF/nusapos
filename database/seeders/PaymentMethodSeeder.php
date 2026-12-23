<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    /**
     * Seed the application's default payment methods.
     */
    public function run(): void
    {
        $paymentMethods = [
            [
                'name' => 'Cash',
                'code' => 'cash',
            ],
            [
                'name' => 'Transfer',
                'code' => 'transfer',
            ],
            [
                'name' => 'QRIS',
                'code' => 'qris',
            ],
        ];

        foreach ($paymentMethods as $paymentMethod) {
            PaymentMethod::firstOrCreate(
                ['code' => $paymentMethod['code']],
                [
                    'name' => $paymentMethod['name'],
                    'is_active' => true,
                ],
            );
        }
    }
}
