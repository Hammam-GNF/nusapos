<?php

namespace Tests\Feature\Sales;

use App\Models\CashierShift;
use App\Models\InventoryStock;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\Sales\SaleCartService;
use App\Services\Shifts\CashierShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PosPaymentTest extends TestCase
{
    use RefreshDatabase;

    private PaymentMethod $cash;

    private PaymentMethod $transfer;

    private PaymentMethod $qris;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cash = $this->createPaymentMethod(
            'Cash',
            'cash'
        );

        $this->transfer = $this->createPaymentMethod(
            'Transfer',
            'transfer'
        );

        $this->qris = $this->createPaymentMethod(
            'QRIS',
            'qris'
        );
    }

    private function createPaymentMethod(
        string $name,
        string $code,
        bool $isActive = true
    ): PaymentMethod {
        return PaymentMethod::query()->create([
            'name' => $name,
            'code' => $code,
            'is_active' => $isActive,
        ]);
    }

    private function createStore(): Store
    {
        return Store::query()->create([
            'name' => 'Toko Testing',
            'code' => 'TOKO-TEST',
            'is_active' => true,
        ]);
    }

    private function createCashier(Store $store): User
    {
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

    private function openCashierShift(User $cashier): void
    {
        app(CashierShiftService::class)->open(
            $cashier,
            100000
        );
    }

    private function createProductWithStock(
        Store $store,
        int $sellingPrice = 10000,
        string $stockQuantity = '10.000'
    ): Product {
        $product = Product::factory()->create([
            'selling_price' => $sellingPrice,
            'is_active' => true,
        ]);

        InventoryStock::query()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => $stockQuantity,
            'average_cost' => 6000,
        ]);

        return $product;
    }

    private function createDraftWithProduct(
        User $user,
        Product $product,
        string $quantity = '2'
    ): Sale {
        $item = app(SaleCartService::class)->addItem(
            $user,
            $product->id,
            $quantity
        );

        return Sale::query()->findOrFail($item->sale_id);
    }

    public function test_pos_displays_active_payment_methods(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->openCashierShift($cashier);

        $inactiveMethod = $this->createPaymentMethod(
            'Inactive Method',
            'inactive',
            false
        );

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->assertSee('Cash')
            ->assertSee('Transfer')
            ->assertSee('QRIS')
            ->assertDontSee('Inactive Method')
            ->assertSet('paymentMethodId', (string) $this->cash->id);
    }

    public function test_pos_uses_first_active_method_when_cash_is_unavailable(): void
    {
        $this->cash->update([
            'is_active' => false,
        ]);

        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->openCashierShift($cashier);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->assertSet('paymentMethodId', (string) $this->transfer->id)
            ->assertSee('Transfer')
            ->assertDontSee('Cash Received (Rp)');
    }

    public function test_cashier_can_complete_pos_transaction_with_cash(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->openCashierShift($cashier);

        $product = $this->createProductWithStock($store);

        $sale = $this->createDraftWithProduct(
            $cashier,
            $product
        );

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('receivedAmount', '25000')
            ->call('checkout')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_COMPLETED,
            'total_amount' => 20000,
        ]);

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'payment_method_id' => $this->cash->id,
            'amount' => 20000,
            'received_amount' => 25000,
            'change_amount' => 5000,
            'reference_number' => null,
            'status' => Payment::STATUS_PAID,
        ]);

        $this->assertDatabaseCount('payments', 1);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => '8.000',
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'movement_type' => 'sale_out',
        ]);
    }

    public function test_cashier_can_complete_pos_transaction_with_transfer(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->openCashierShift($cashier);

        $product = $this->createProductWithStock($store);

        $sale = $this->createDraftWithProduct(
            $cashier,
            $product
        );

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('paymentMethodId', (string) $this->transfer->id)
            ->set('referenceNumber', 'TRF-20261223-001')
            ->call('checkout')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_COMPLETED,
        ]);

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'payment_method_id' => $this->transfer->id,
            'amount' => 20000,
            'received_amount' => null,
            'change_amount' => 0,
            'reference_number' => 'TRF-20261223-001',
            'status' => Payment::STATUS_PAID,
        ]);

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_cashier_can_complete_pos_transaction_with_qris(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->openCashierShift($cashier);

        $product = $this->createProductWithStock($store);

        $sale = $this->createDraftWithProduct(
            $cashier,
            $product
        );

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('paymentMethodId', (string) $this->qris->id)
            ->set('referenceNumber', 'QRIS-20261223-001')
            ->call('checkout')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_COMPLETED,
        ]);

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'payment_method_id' => $this->qris->id,
            'amount' => 20000,
            'received_amount' => null,
            'change_amount' => 0,
            'reference_number' => 'QRIS-20261223-001',
            'status' => Payment::STATUS_PAID,
        ]);

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_non_cash_payment_requires_reference_number(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->openCashierShift($cashier);

        $product = $this->createProductWithStock($store);

        $sale = $this->createDraftWithProduct(
            $cashier,
            $product
        );

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('paymentMethodId', (string) $this->transfer->id)
            ->set('referenceNumber', '')
            ->call('checkout')
            ->assertHasErrors([
                'referenceNumber',
            ]);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseCount('payments', 0);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => '10.000',
        ]);
    }

    public function test_non_cash_payment_rejects_reference_longer_than_150_characters(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->openCashierShift($cashier);

        $product = $this->createProductWithStock($store);

        $sale = $this->createDraftWithProduct(
            $cashier,
            $product
        );

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('paymentMethodId', (string) $this->transfer->id)
            ->set('referenceNumber', str_repeat('A', 151))
            ->call('checkout')
            ->assertHasErrors([
                'referenceNumber',
            ]);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_inactive_payment_method_cannot_be_used_for_checkout(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->openCashierShift($cashier);

        $product = $this->createProductWithStock($store);

        $sale = $this->createDraftWithProduct(
            $cashier,
            $product
        );

        $this->actingAs($cashier);

        $component = Volt::test('pages.sales.pos')
            ->assertSet('paymentMethodId', (string) $this->cash->id);

        $component->set(
            'paymentMethodId',
            (string) $this->transfer->id
        );

        $component->set(
            'referenceNumber',
            'TRF-INACTIVE-001'
        );

        // Deactivate Transfer after the POS component has selected it.
        $this->transfer->update([
            'is_active' => false,
        ]);

        $component
            ->call('checkout')
            ->assertHasErrors([
                'paymentMethodId',
            ]);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseCount('payments', 0);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => '10.000',
        ]);
    }

    public function test_changing_payment_method_resets_previous_payment_inputs(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('receivedAmount', '25000')
            ->set('paymentMethodId', (string) $this->transfer->id)
            ->assertSet('receivedAmount', '')
            ->assertSet('referenceNumber', '')
            ->set('referenceNumber', 'TRF-OLD-001')
            ->set('paymentMethodId', (string) $this->qris->id)
            ->assertSet('referenceNumber', '')
            ->assertSet('receivedAmount', '');
    }

    public function test_pos_disables_checkout_when_no_active_payment_method_exists(): void
    {
        $this->cash->update([
            'is_active' => false,
        ]);

        $this->transfer->update([
            'is_active' => false,
        ]);

        $this->qris->update([
            'is_active' => false,
        ]);

        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->openCashierShift($cashier);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->assertSee('No active payment methods available.')
            ->assertDontSee('Complete Payment');
    }

    public function test_pos_rejects_checkout_without_active_shift(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->openCashierShift($cashier);

        $product = $this->createProductWithStock($store);

        $sale = $this->createDraftWithProduct(
            $cashier,
            $product
        );

        $shiftService = app(CashierShiftService::class);
        $activeShift = $shiftService->getActiveShift($cashier);

        $this->assertNotNull($activeShift);

        $activeShift->update([
            'status' => CashierShift::STATUS_CLOSED,
        ]);

        $this->assertNull(
            $shiftService->getActiveShift($cashier)
        );

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('receivedAmount', '25000')
            ->call('checkout')
            ->assertHasErrors(['shift']);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
            'cashier_shift_id' => null,
        ]);

        $this->assertDatabaseCount('payments', 0);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => '10.000',
        ]);
    }

    public function test_pos_requires_open_shift_before_showing_workspace(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->assertSee('Cash Register Shift')
            ->assertSee('Shift Closed')
            ->assertSee('Open Shift')
            ->assertDontSee('Complete Payment');

        $this->assertDatabaseCount('cashier_shifts', 0);
    }

    public function test_cashier_can_open_shift_from_pos(): void
    {
        $store = $this->createStore();
        $cashier = $this->createCashier($store);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->assertSee('Shift Closed')
            ->set('openingBalance', '100000')
            ->call('openShift')
            ->assertHasNoErrors()
            ->assertDontSee('Shift Closed')
            ->assertSee('Transfer');

        $this->assertDatabaseHas('cashier_shifts', [
            'store_id' => $store->id,
            'user_id' => $cashier->id,
            'status' => 'open',
            'opening_balance' => 100000,
        ]);

        $this->assertDatabaseCount('cashier_shifts', 1);
    }
}
