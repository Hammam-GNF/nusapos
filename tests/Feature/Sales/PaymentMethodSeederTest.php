<?php

namespace Tests\Feature\Sales;

use App\Models\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentMethodSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_method_seeder_creates_default_methods(): void
    {
        $this->seed(\Database\Seeders\PaymentMethodSeeder::class);

        $this->assertDatabaseHas('payment_methods', [
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('payment_methods', [
            'name' => 'Transfer',
            'code' => 'transfer',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('payment_methods', [
            'name' => 'QRIS',
            'code' => 'qris',
            'is_active' => true,
        ]);

        $this->assertSame(3, PaymentMethod::count());
    }

    public function test_payment_method_seeder_does_not_create_duplicates(): void
    {
        $seeder = new \Database\Seeders\PaymentMethodSeeder();

        $seeder->run();
        $seeder->run();

        $this->assertSame(3, PaymentMethod::count());

        $this->assertSame(1, PaymentMethod::where('code', 'cash')->count());
        $this->assertSame(1, PaymentMethod::where('code', 'transfer')->count());
        $this->assertSame(1, PaymentMethod::where('code', 'qris')->count());
    }

    public function test_payment_method_seeder_preserves_existing_configuration(): void
    {
        PaymentMethod::create([
            'name' => 'Cash Custom',
            'code' => 'cash',
            'is_active' => false,
        ]);

        $this->seed(\Database\Seeders\PaymentMethodSeeder::class);

        $this->assertDatabaseHas('payment_methods', [
            'name' => 'Cash Custom',
            'code' => 'cash',
            'is_active' => false,
        ]);

        $this->assertDatabaseHas('payment_methods', [
            'name' => 'Transfer',
            'code' => 'transfer',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('payment_methods', [
            'name' => 'QRIS',
            'code' => 'qris',
            'is_active' => true,
        ]);

        $this->assertSame(3, PaymentMethod::count());
    }
}
