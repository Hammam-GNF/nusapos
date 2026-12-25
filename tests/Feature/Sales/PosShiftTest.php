<?php

namespace Tests\Feature\Sales;

use App\Models\CashierShift;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\Sales\SaleCartService;
use App\Services\Shifts\CashierShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PosShiftTest extends TestCase
{
    use RefreshDatabase;

    private function createCashier(): User
    {
        $store = Store::query()->create([
            'name' => 'Toko Testing',
            'code' => 'TOKO-TEST',
            'is_active' => true,
        ]);

        $role = Role::query()->firstOrCreate(
            ['slug' => 'cashier'],
            ['name' => 'Cashier']
        );

        return User::factory()->create([
            'role_id' => $role->id,
            'store_id' => $store->id,
            'email_verified_at' => now(),
        ]);
    }

    public function test_cashier_can_close_shift_from_pos(): void
    {
        $cashier = $this->createCashier();

        $shift = app(CashierShiftService::class)
            ->open($cashier, 100000);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->assertSee('Shift Open')
            ->set('actualBalance', '100000')
            ->set('closingNotes', 'Shift selesai.')
            ->call('closeShift')
            ->assertHasNoErrors()
            ->assertSee('Shift closed successfully.')
            ->assertSee('Shift Closed')
            ->assertDontSee('Complete Payment');

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_CLOSED,
            'expected_balance' => 100000,
            'actual_balance' => 100000,
            'difference' => 0,
            'closing_notes' => 'Shift selesai.',
        ]);

        $this->assertNotNull($shift->fresh()->closed_at);
    }

    public function test_cashier_can_close_shift_with_zero_balance(): void
    {
        $cashier = $this->createCashier();

        $shift = app(CashierShiftService::class)
            ->open($cashier, 0);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('actualBalance', '0')
            ->call('closeShift')
            ->assertHasNoErrors()
            ->assertSee('Shift Closed');

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_CLOSED,
            'actual_balance' => 0,
            'closing_notes' => null,
        ]);
    }

    public function test_pos_rejects_invalid_actual_balance(): void
    {
        $cashier = $this->createCashier();

        $shift = app(CashierShiftService::class)
            ->open($cashier, 100000);

        $this->actingAs($cashier);

        $component = Volt::test('pages.sales.pos');

        foreach (['', '-1', '100.50', 'abc', '100000000000000'] as $value) {
            $component
                ->set('actualBalance', $value)
                ->call('closeShift')
                ->assertHasErrors(['actualBalance']);
        }

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_OPEN,
        ]);
    }

    public function test_pos_rejects_closing_notes_over_1000_characters(): void
    {
        $cashier = $this->createCashier();

        $shift = app(CashierShiftService::class)
            ->open($cashier, 100000);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('actualBalance', '100000')
            ->set('closingNotes', str_repeat('a', 1001))
            ->call('closeShift')
            ->assertHasErrors(['closingNotes']);

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_OPEN,
        ]);
    }

    public function test_pos_cannot_close_shift_with_pending_cart(): void
    {
        $cashier = $this->createCashier();

        $shift = app(CashierShiftService::class)
            ->open($cashier, 100000);

        $product = Product::factory()->create([
            'selling_price' => 10000,
            'is_active' => true,
        ]);

        InventoryStock::query()->create([
            'store_id' => $cashier->store_id,
            'product_id' => $product->id,
            'quantity' => '10.000',
            'average_cost' => 6000,
        ]);

        app(SaleCartService::class)->addItem(
            $cashier,
            $product->id,
            '2'
        );

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('actualBalance', '100000')
            ->call('closeShift')
            ->assertHasErrors(['closeShift'])
            ->assertSee('Selesaikan atau kosongkan keranjang sebelum menutup shift.')
            ->assertSee('Shift Open');

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_OPEN,
        ]);
    }
}
