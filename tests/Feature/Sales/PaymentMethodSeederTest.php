<?php

namespace Tests\Feature\Sales;

use App\Models\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentMethodSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_method_seeder_creates_cash_method(): void
    {
        $this->seed(\Database\Seeders\PaymentMethodSeeder::class);

        $this->assertDatabaseHas('payment_methods', [
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);

        $this->assertSame(1, PaymentMethod::count());
    }

    public function test_payment_method_seeder_does_not_create_duplicate_cash_method(): void
    {
        $seeder = new \Database\Seeders\PaymentMethodSeeder();

        $seeder->run();
        $seeder->run();

        $this->assertSame(1, PaymentMethod::where('code', 'cash')->count());
    }

    public function test_payment_method_seeder_preserves_existing_cash_configuration(): void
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

        $this->assertSame(1, PaymentMethod::count());
    }
}
