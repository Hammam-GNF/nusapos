<?php

namespace Tests\Feature\Inventory;

use App\Models\Category;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class InventoryOverviewTest extends TestCase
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

    public function test_owner_can_access_inventory_overview(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $response = $this->actingAs($owner)
            ->get(route('inventory.index'));

        $response->assertOk();
        $response->assertSee('Inventory Overview');
        $response->assertSee('Stock List');
    }

    public function test_admin_can_access_inventory_overview(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $response = $this->actingAs($admin)
            ->get(route('inventory.index'));

        $response->assertOk();
    }

    public function test_cashier_can_access_inventory_overview(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $response = $this->actingAs($cashier)
            ->get(route('inventory.index'));

        $response->assertOk();
    }

    public function test_guest_cannot_access_inventory_overview(): void
    {
        $response = $this->get(route('inventory.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_user_cannot_access_inventory_overview_without_store(): void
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

        $response = $this->actingAs($user)
            ->get(route('inventory.index'));

        $response->assertForbidden();
    }

    public function test_user_cannot_access_inventory_overview_when_store_is_inactive(): void
    {
        $store = $this->createStore(
            isActive: false,
        );

        $owner = $this->createUserWithRole('owner', $store);

        $response = $this->actingAs($owner)
            ->get(route('inventory.index'));

        $response->assertForbidden();
    }

    public function test_inventory_overview_only_shows_active_products(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $activeProduct = $this->createProduct([
            'name' => 'Produk Aktif',
            'sku' => 'SKU-ACTIVE-001',
            'is_active' => true,
        ]);

        $this->createProduct([
            'name' => 'Produk Nonaktif',
            'sku' => 'SKU-INACTIVE-001',
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->assertSee('Produk Aktif')
            ->assertDontSee('Produk Nonaktif');
    }

    public function test_product_without_inventory_stock_is_displayed_with_zero_quantity(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'name' => 'Produk Tanpa Stok',
            'sku' => 'SKU-NOSTOCK-001',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->assertSee('Produk Tanpa Stok')
            ->assertSee('0')
            ->assertSee('Out of Stock');

        $this->assertDatabaseMissing('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);
    }

    public function test_inventory_overview_only_displays_stock_from_current_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);

        $product = $this->createProduct([
            'name' => 'Produk Multi Store',
            'sku' => 'SKU-MULTI-001',
        ]);

        $this->createInventoryStock(
            $storeA,
            $product,
            '5.000',
            10000,
        );

        $this->createInventoryStock(
            $storeB,
            $product,
            '20.000',
            20000,
        );

        $this->actingAs($ownerA);

        Volt::test('pages.inventory.index')
            ->assertSee('Produk Multi Store')
            ->assertSee('5')
            ->assertSee('Rp 10.000')
            ->assertSee('Rp 50.000')
            ->assertDontSee('Rp 20.000')
            ->assertDontSee('Rp 400.000');
    }

    public function test_inventory_summary_is_calculated_correctly(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $productA = $this->createProduct([
            'name' => 'Produk Stok A',
        ]);

        $productB = $this->createProduct([
            'name' => 'Produk Stok B',
        ]);

        $productC = $this->createProduct([
            'name' => 'Produk Tanpa Stok',
        ]);

        $this->createInventoryStock(
            $store,
            $productA,
            '2.500',
            10000,
        );

        $this->createInventoryStock(
            $store,
            $productB,
            '3.000',
            20000,
        );

        $this->createProduct([
            'name' => 'Produk Nonaktif Summary',
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->assertSee('3')
            ->assertSee('2')
            ->assertSee('1')
            ->assertSee('Rp 85.000');

        $this->assertDatabaseMissing('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $productC->id,
        ]);
    }

    public function test_inventory_search_can_find_product_by_name(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createProduct([
            'name' => 'Mineral Water Special',
            'sku' => 'SKU-WATER-001',
        ]);

        $this->createProduct([
            'name' => 'Other Product',
            'sku' => 'SKU-OTHER-001',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->set('search', 'Mineral Water')
            ->assertSee('Mineral Water Special')
            ->assertDontSee('Other Product');
    }

    public function test_inventory_search_can_find_product_by_sku(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createProduct([
            'name' => 'Produk Pertama',
            'sku' => 'SKU-SEARCH-001',
        ]);

        $this->createProduct([
            'name' => 'Produk Kedua',
            'sku' => 'SKU-OTHER-002',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->set('search', 'SKU-SEARCH-001')
            ->assertSee('Produk Pertama')
            ->assertDontSee('Produk Kedua');
    }

    public function test_inventory_search_can_find_product_by_barcode(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createProduct([
            'name' => 'Produk Barcode Match',
            'barcode' => '8991234567890',
        ]);

        $this->createProduct([
            'name' => 'Produk Barcode Other',
            'barcode' => '8999876543210',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->set('search', '8991234567890')
            ->assertSee('Produk Barcode Match')
            ->assertDontSee('Produk Barcode Other');
    }

    public function test_inventory_can_filter_products_by_category(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $categoryA = Category::factory()->create([
            'name' => 'Category A',
        ]);

        $categoryB = Category::factory()->create([
            'name' => 'Category B',
        ]);

        $this->createProduct([
            'name' => 'Product Category A',
            'category_id' => $categoryA->id,
        ]);

        $this->createProduct([
            'name' => 'Product Category B',
            'category_id' => $categoryB->id,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->set('category', (string) $categoryA->id)
            ->assertSee('Product Category A')
            ->assertDontSee('Product Category B');
    }

    public function test_inventory_can_filter_products_by_in_stock_status(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $inStockProduct = $this->createProduct([
            'name' => 'Product Available',
        ]);

        $this->createProduct([
            'name' => 'Product Unavailable',
        ]);

        $this->createInventoryStock(
            $store,
            $inStockProduct,
            '5.000',
            10000,
        );

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->set('status', 'in_stock')
            ->assertSee('Product Available')
            ->assertDontSee('Product Unavailable');
    }

    public function test_inventory_can_filter_products_by_out_of_stock_status(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $inStockProduct = $this->createProduct([
            'name' => 'Product Available',
        ]);

        $this->createProduct([
            'name' => 'Product Unavailable',
        ]);

        $this->createInventoryStock(
            $store,
            $inStockProduct,
            '5.000',
            10000,
        );

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->set('status', 'out_of_stock')
            ->assertSee('Product Unavailable')
            ->assertDontSee('Product Available');
    }

    public function test_inventory_can_sort_products_by_quantity(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $productA = $this->createProduct([
            'name' => 'Product Quantity A',
        ]);

        $productB = $this->createProduct([
            'name' => 'Product Quantity B',
        ]);

        $this->createInventoryStock(
            $store,
            $productA,
            '2.000',
            10000,
        );

        $this->createInventoryStock(
            $store,
            $productB,
            '10.000',
            10000,
        );

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->call('sort', 'quantity')
            ->assertSeeInOrder([
                'Product Quantity A',
                'Product Quantity B',
            ])
            ->call('sort', 'quantity')
            ->assertSeeInOrder([
                'Product Quantity B',
                'Product Quantity A',
            ]);
    }

    public function test_inventory_sort_rejects_unsupported_column(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->set('sortBy', 'name')
            ->call('sort', 'unsupported_column')
            ->assertSet('sortBy', 'name');
    }

    public function test_inventory_pagination_displays_ten_products_per_page(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        for ($index = 1; $index <= 11; $index++) {
            $this->createProduct([
                'name' => sprintf('Pagination Product %02d', $index),
                'sku' => sprintf('SKU-PAGINATION-%03d', $index),
            ]);
        }

        $this->actingAs($owner);

        Volt::test('pages.inventory.index')
            ->assertSee('Pagination Product 01')
            ->assertSee('Pagination Product 10')
            ->assertDontSee('Pagination Product 11')
            ->call('nextPage')
            ->assertSee('Pagination Product 11');
    }
}
