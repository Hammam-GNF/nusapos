<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryStockDetailsTest extends TestCase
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

    public function test_owner_can_access_inventory_stock_details(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'name' => 'Produk Testing',
            'sku' => 'SKU-DETAIL-001',
        ]);

        $response = $this->actingAs($owner)
            ->get(route('inventory.show', $product));

        $response->assertOk();
        $response->assertSee('Stock Details');
        $response->assertSee('Produk Testing');
        $response->assertSee('Inventory Summary');
        $response->assertSee('Stock Information');
    }

    public function test_admin_can_access_inventory_stock_details(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $product = $this->createProduct();

        $response = $this->actingAs($admin)
            ->get(route('inventory.show', $product));

        $response->assertOk();
    }

    public function test_cashier_can_access_inventory_stock_details(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $product = $this->createProduct();

        $response = $this->actingAs($cashier)
            ->get(route('inventory.show', $product));

        $response->assertOk();
    }

    public function test_guest_cannot_access_inventory_stock_details(): void
    {
        $product = $this->createProduct();

        $response = $this->get(route('inventory.show', $product));

        $response->assertRedirect(route('login'));
    }

    public function test_user_without_store_cannot_access_inventory_stock_details(): void
    {
        $role = Role::firstOrCreate(
            ['slug' => 'owner'],
            ['name' => 'Owner'],
        );

        $user = User::factory()->create([
            'role_id' => $role->id,
            'store_id' => null,
            'email_verified_at' => now(),
        ]);

        $product = $this->createProduct();

        $response = $this->actingAs($user)
            ->get(route('inventory.show', $product));

        $response->assertForbidden();
    }

    public function test_user_with_inactive_store_cannot_access_inventory_stock_details(): void
    {
        $store = $this->createStore(
            isActive: false,
        );

        $owner = $this->createUserWithRole('owner', $store);
        $product = $this->createProduct();

        $response = $this->actingAs($owner)
            ->get(route('inventory.show', $product));

        $response->assertForbidden();
    }

    public function test_inactive_product_cannot_be_accessed(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'name' => 'Produk Nonaktif',
            'is_active' => false,
        ]);

        $response = $this->actingAs($owner)
            ->get(route('inventory.show', $product));

        $response->assertNotFound();
    }

    public function test_product_without_inventory_stock_displays_zero_values(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'name' => 'Produk Tanpa Stok',
            'sku' => 'SKU-NOSTOCK-DETAIL',
        ]);

        $response = $this->actingAs($owner)
            ->get(route('inventory.show', $product));

        $response->assertOk();
        $response->assertSee('Produk Tanpa Stok');
        $response->assertSee('Current Quantity');
        $response->assertSee('Average Cost');
        $response->assertSee('Inventory Value');
        $response->assertSee('No inventory record found.');
        $response->assertSee('Out of Stock');

        $this->assertDatabaseMissing('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);
    }

    public function test_inventory_stock_details_display_correct_values(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'name' => 'Produk Stok Tersedia',
            'sku' => 'SKU-STOCK-DETAIL',
        ]);

        $stock = $this->createInventoryStock(
            $store,
            $product,
            '12.500',
            15000,
        );

        $response = $this->actingAs($owner)
            ->get(route('inventory.show', $product));

        $response->assertOk();
        $response->assertSee('Produk Stok Tersedia');
        $response->assertSee('12,5');
        $response->assertSee('Rp 15.000');
        $response->assertSee('Rp 187.500');
        $response->assertSee('In Stock');
        $response->assertSee('#' . $stock->id);
    }

    public function test_inventory_stock_details_only_display_stock_from_current_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);

        $product = $this->createProduct([
            'name' => 'Produk Multi Store',
            'sku' => 'SKU-MULTI-DETAIL',
        ]);

        $stockA = $this->createInventoryStock(
            $storeA,
            $product,
            '5.000',
            10000,
        );

        $stockB = $this->createInventoryStock(
            $storeB,
            $product,
            '20.000',
            20000,
        );

        $response = $this->actingAs($ownerA)
            ->get(route('inventory.show', $product));

        $response->assertOk();
        $response->assertSee('Produk Multi Store');
        $response->assertSee('5');
        $response->assertSee('Rp 10.000');
        $response->assertSee('Rp 50.000');
        $response->assertSee('#' . $stockA->id);
        $response->assertDontSee('Rp 20.000');
        $response->assertDontSee('Rp 400.000');
    }

    public function test_opening_inventory_stock_details_does_not_modify_stock(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct();

        $stock = $this->createInventoryStock(
            $store,
            $product,
            '15.250',
            12500,
        );

        $originalQuantity = $stock->quantity;
        $originalAverageCost = $stock->average_cost;
        $originalUpdatedAt = $stock->updated_at;

        $response = $this->actingAs($owner)
            ->get(route('inventory.show', $product));

        $response->assertOk();

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => $originalQuantity,
            'average_cost' => $originalAverageCost,
            'updated_at' => $originalUpdatedAt,
        ]);
    }
}
