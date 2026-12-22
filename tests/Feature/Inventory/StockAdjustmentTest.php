<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class StockAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private function createStore(
        string $name = 'Toko Testing',
        string $code = 'TOKO-TEST',
        bool $isActive = true,
    ): Store {
        return Store::factory()->create([
            'name' => $name,
            'code' => $code,
            'is_active' => $isActive,
        ]);
    }

    private function createUserWithRole(
        string $role,
        Store $store,
    ): User {
        $roleModel = Role::firstOrCreate(
            ['slug' => $role],
            ['name' => ucfirst($role)],
        );

        return User::factory()->create([
            'role_id' => $roleModel->id,
            'store_id' => $store->id,
            'email_verified_at' => now(),
        ]);
    }

    private function createProduct(array $attributes = []): Product
    {
        return Product::factory()->create($attributes);
    }

    private function createInventoryStock(
        Store $store,
        Product $product,
        string $quantity,
        int $averageCost,
    ): InventoryStock {
        return InventoryStock::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'average_cost' => $averageCost,
        ]);
    }

    public function test_owner_can_access_stock_adjustment_page(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $response = $this->actingAs($owner)
            ->get(route('inventory.adjustments.create'));

        $response->assertOk();
        $response->assertSee('Stock Adjustment');
        $response->assertSee('Adjustment Reason');
    }

    public function test_admin_can_access_stock_adjustment_page(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $response = $this->actingAs($admin)
            ->get(route('inventory.adjustments.create'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_stock_adjustment_page(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $response = $this->actingAs($cashier)
            ->get(route('inventory.adjustments.create'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_stock_adjustment_page(): void
    {
        $response = $this->get(route('inventory.adjustments.create'));

        $response->assertRedirect(route('login'));
    }

    public function test_stock_in_creates_inventory_stock_and_movement(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'name' => 'Produk Stock In',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_in')
            ->set('quantity', '10.500')
            ->set('notes', 'Initial physical stock count')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Stock adjustment has been recorded successfully.');

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => '10.500',
            'average_cost' => 0,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $owner->id,
            'movement_type' => 'adjustment_in',
            'quantity' => '10.500',
            'stock_before' => '0.000',
            'stock_after' => '10.500',
            'notes' => 'Initial physical stock count',
        ]);

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_stock_in_updates_existing_inventory_stock(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct();

        $stock = $this->createInventoryStock(
            $store,
            $product,
            '10.250',
            15000,
        );

        $this->actingAs($owner);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_in')
            ->set('quantity', '2.500')
            ->set('notes', 'Physical stock correction')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '12.750',
            'average_cost' => 15000,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'movement_type' => 'adjustment_in',
            'quantity' => '2.500',
            'stock_before' => '10.250',
            'stock_after' => '12.750',
        ]);
    }

    public function test_stock_out_decreases_inventory_stock(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct();

        $stock = $this->createInventoryStock(
            $store,
            $product,
            '15.500',
            20000,
        );

        $this->actingAs($owner);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_out')
            ->set('quantity', '5.250')
            ->set('notes', 'Damaged products')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.250',
            'average_cost' => 20000,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'movement_type' => 'adjustment_out',
            'quantity' => '5.250',
            'stock_before' => '15.500',
            'stock_after' => '10.250',
            'notes' => 'Damaged products',
        ]);
    }

    public function test_stock_out_cannot_exceed_available_stock(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct();

        $stock = $this->createInventoryStock(
            $store,
            $product,
            '5.000',
            10000,
        );

        $this->actingAs($owner);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_out')
            ->set('quantity', '6.000')
            ->set('notes', 'Invalid stock reduction')
            ->call('save')
            ->assertHasErrors(['quantity']);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '5.000',
            'average_cost' => 10000,
        ]);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_stock_out_is_rejected_when_inventory_record_does_not_exist(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct();

        $this->actingAs($owner);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_out')
            ->set('quantity', '1.000')
            ->set('notes', 'Invalid stock reduction')
            ->call('save')
            ->assertHasErrors(['quantity']);

        $this->assertDatabaseMissing('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_adjustment_requires_a_reason(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct();

        $this->actingAs($owner);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_in')
            ->set('quantity', '5.000')
            ->set('notes', '')
            ->call('save')
            ->assertHasErrors(['notes']);

        $this->assertDatabaseMissing('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_adjustment_rejects_zero_quantity(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct();

        $this->actingAs($owner);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_in')
            ->set('quantity', '0.000')
            ->set('notes', 'Test zero quantity')
            ->call('save')
            ->assertHasErrors(['quantity']);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_adjustment_rejects_quantity_with_more_than_three_decimal_places(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct();

        $this->actingAs($owner);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_in')
            ->set('quantity', '1.1234')
            ->set('notes', 'Test decimal precision')
            ->call('save')
            ->assertHasErrors(['quantity']);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_adjustment_rejects_inactive_product(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_in')
            ->set('quantity', '5.000')
            ->set('notes', 'Inactive product adjustment')
            ->call('save')
            ->assertHasErrors(['productId']);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_adjustment_only_changes_stock_in_current_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);

        $product = $this->createProduct();

        $stockB = $this->createInventoryStock(
            $storeB,
            $product,
            '20.000',
            25000,
        );

        $this->actingAs($ownerA);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_in')
            ->set('quantity', '5.000')
            ->set('notes', 'Store A stock correction')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $storeA->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stockB->id,
            'store_id' => $storeB->id,
            'quantity' => '20.000',
            'average_cost' => 25000,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $storeA->id,
            'product_id' => $product->id,
            'movement_type' => 'adjustment_in',
            'stock_before' => '0.000',
            'stock_after' => '5.000',
        ]);

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_adjustment_trims_reason_before_saving(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct();

        $this->actingAs($owner);

        Volt::test('pages.inventory.adjustments.create')
            ->set('productId', (string) $product->id)
            ->set('adjustmentType', 'adjustment_in')
            ->set('quantity', '3.000')
            ->set('notes', '  Physical stock correction  ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('stock_movements', [
            'notes' => 'Physical stock correction',
        ]);
    }
}
