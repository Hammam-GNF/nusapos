<?php

namespace Database\Seeders\Demo;

use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (
            ! app()->environment('demo') ||
            DB::connection()->getDatabaseName() !== 'nusapos_demo'
        ) {
            throw new RuntimeException(
                'Demo data can only be seeded into the nusapos_demo database in the demo environment.'
            );
        }

        DB::transaction(function (): void {
            $this->call([
                RoleSeeder::class,
                UnitSeeder::class,
                PaymentMethodSeeder::class,
                DemoMasterDataSeeder::class,
                DemoTransactionSeeder::class,
                DemoSalesSeeder::class,
                DemoExpenseSeeder::class,
            ]);
        });
    }
}
