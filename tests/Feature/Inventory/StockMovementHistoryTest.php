<?php

namespace Tests\Feature\Inventory;

use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class StockMovementHistoryTest extends TestCase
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

    private function createMovement(
        Store $store,
        Product $product,
        ?User $user = null,
        array $attributes = [],
    ): StockMovement {
        $createdAt = $attributes['created_at'] ?? now();

        unset($attributes['created_at']);

        $movement = StockMovement::create(array_merge([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $user?->id,
            'movement_type' => 'purchase_in',
            'quantity' => '10.000',
            'stock_before' => '0.000',
            'stock_after' => '10.000',
            'notes' => null,
        ], $attributes));

        $movement->created_at = $createdAt;
        $movement->save();

        return $movement;
    }

    public function test_owner_can_access_stock_movement_history(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $response = $this->actingAs($owner)
            ->get(route('inventory.movements.index'));

        $response->assertOk();
        $response->assertSee('Stock Movement History');
        $response->assertSee('Movement Records');
    }

    public function test_admin_can_access_stock_movement_history(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $response = $this->actingAs($admin)
            ->get(route('inventory.movements.index'));

        $response->assertOk();
    }

    public function test_cashier_can_access_stock_movement_history(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $response = $this->actingAs($cashier)
            ->get(route('inventory.movements.index'));

        $response->assertOk();
    }

    public function test_guest_cannot_access_stock_movement_history(): void
    {
        $response = $this->get(route('inventory.movements.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_user_without_store_cannot_access_stock_movement_history(): void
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
            ->get(route('inventory.movements.index'));

        $response->assertForbidden();
    }

    public function test_user_with_inactive_store_cannot_access_stock_movement_history(): void
    {
        $store = $this->createStore(
            'Toko Nonaktif',
            'TOKO-NONAKTIF',
            false,
        );

        $owner = $this->createUserWithRole('owner', $store);

        $response = $this->actingAs($owner)
            ->get(route('inventory.movements.index'));

        $response->assertForbidden();
    }

    public function test_history_only_displays_movements_from_current_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);
        $ownerB = $this->createUserWithRole('owner', $storeB);

        $productA = $this->createProduct([
            'name' => 'Produk Toko A',
            'sku' => 'SKU-A',
        ]);

        $productB = $this->createProduct([
            'name' => 'Produk Toko B',
            'sku' => 'SKU-B',
        ]);

        $this->createMovement(
            $storeA,
            $productA,
            $ownerA,
            ['notes' => 'Movement belonging to Store A'],
        );

        $this->createMovement(
            $storeB,
            $productB,
            $ownerB,
            ['notes' => 'Movement belonging to Store B'],
        );

        $this->actingAs($ownerA);

        Volt::test('pages.inventory.movements.index')
            ->assertSee('Produk Toko A')
            ->assertSee('Movement belonging to Store A')
            ->assertDontSee('Produk Toko B')
            ->assertDontSee('Movement belonging to Store B');
    }

    public function test_history_can_search_by_product_name(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $productA = $this->createProduct([
            'name' => 'Kopi Arabika',
            'sku' => 'KOPI-001',
        ]);

        $productB = $this->createProduct([
            'name' => 'Teh Hijau',
            'sku' => 'TEH-001',
        ]);

        $this->createMovement($store, $productA, $owner);
        $this->createMovement($store, $productB, $owner);

        $this->actingAs($owner);

        Volt::test('pages.inventory.movements.index')
            ->set('search', 'Arabika')
            ->assertSee('Kopi Arabika')
            ->assertDontSee('Teh Hijau');
    }

    public function test_history_can_search_by_product_sku(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $productA = $this->createProduct([
            'name' => 'Produk Pertama',
            'sku' => 'SKU-SEARCH-001',
        ]);

        $productB = $this->createProduct([
            'name' => 'Produk Kedua',
            'sku' => 'SKU-OTHER-002',
        ]);

        $this->createMovement($store, $productA, $owner);
        $this->createMovement($store, $productB, $owner);

        $this->actingAs($owner);

        Volt::test('pages.inventory.movements.index')
            ->set('search', 'SKU-SEARCH-001')
            ->assertSee('Produk Pertama')
            ->assertDontSee('Produk Kedua');
    }

    public function test_history_can_filter_by_movement_type(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchaseProduct = $this->createProduct([
            'name' => 'Produk Purchase',
        ]);

        $adjustmentProduct = $this->createProduct([
            'name' => 'Produk Adjustment',
        ]);

        $this->createMovement(
            $store,
            $purchaseProduct,
            $owner,
            ['movement_type' => 'purchase_in'],
        );

        $this->createMovement(
            $store,
            $adjustmentProduct,
            $owner,
            ['movement_type' => 'adjustment_in'],
        );

        $this->actingAs($owner);

        Volt::test('pages.inventory.movements.index')
            ->set('movementType', 'adjustment_in')
            ->assertSee('Produk Adjustment')
            ->assertDontSee('Produk Purchase')
            ->assertSee('Adjustment In');
    }

    public function test_history_can_filter_by_date_range(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $oldProduct = $this->createProduct([
            'name' => 'Produk Lama',
        ]);

        $recentProduct = $this->createProduct([
            'name' => 'Produk Terbaru',
        ]);

        $this->createMovement(
            $store,
            $oldProduct,
            $owner,
            ['created_at' => now()->subDays(10)],
        );

        $this->createMovement(
            $store,
            $recentProduct,
            $owner,
            ['created_at' => now()->subDays(2)],
        );

        $this->actingAs($owner);

        Volt::test('pages.inventory.movements.index')
            ->set('dateFrom', now()->subDays(3)->format('Y-m-d'))
            ->set('dateTo', now()->format('Y-m-d'))
            ->assertSee('Produk Terbaru')
            ->assertDontSee('Produk Lama');
    }

    public function test_history_ignores_invalid_date_filters(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'name' => 'Produk Valid',
        ]);

        $this->createMovement($store, $product, $owner);

        $this->actingAs($owner);

        Volt::test('pages.inventory.movements.index')
            ->set('dateFrom', '2026-02-30')
            ->set('dateTo', 'invalid-date')
            ->assertSee('Produk Valid');
    }

    public function test_history_can_display_inactive_products(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'name' => 'Produk Nonaktif',
            'is_active' => false,
        ]);

        $this->createMovement($store, $product, $owner);

        $this->actingAs($owner);

        Volt::test('pages.inventory.movements.index')
            ->assertSee('Produk Nonaktif');
    }

    public function test_history_displays_deleted_user_fallback(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'name' => 'Produk Tanpa User',
        ]);

        $movement = $this->createMovement(
            $store,
            $product,
            $owner,
        );

        $movement->update([
            'user_id' => null,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.inventory.movements.index')
            ->assertSee('Deleted User');
    }

    public function test_history_displays_movement_details(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct([
            'name' => 'Produk Detail',
            'sku' => 'DETAIL-001',
        ]);

        $this->createMovement(
            $store,
            $product,
            $owner,
            [
                'movement_type' => 'adjustment_out',
                'quantity' => '2.500',
                'stock_before' => '10.000',
                'stock_after' => '7.500',
                'notes' => 'Damaged products',
            ],
        );

        $this->actingAs($owner);

        Volt::test('pages.inventory.movements.index')
            ->assertSee('Produk Detail')
            ->assertSee('DETAIL-001')
            ->assertSee('Adjustment Out')
            ->assertSee('2,5')
            ->assertSee('10')
            ->assertSee('7,5')
            ->assertSee('Damaged products')
            ->assertSee($owner->name);
    }

    public function test_history_is_ordered_from_newest_to_oldest(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $oldProduct = $this->createProduct([
            'name' => 'Produk Lama',
        ]);

        $newProduct = $this->createProduct([
            'name' => 'Produk Baru',
        ]);

        $this->createMovement(
            $store,
            $oldProduct,
            $owner,
            ['created_at' => now()->subDays(2)],
        );

        $this->createMovement(
            $store,
            $newProduct,
            $owner,
            ['created_at' => now()],
        );

        $this->actingAs($owner);

        Volt::test('pages.inventory.movements.index')
            ->assertSeeInOrder([
                'Produk Baru',
                'Produk Lama',
            ]);
    }

    public function test_history_is_paginated_by_ten_records(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = $this->createProduct();

        foreach (range(1, 12) as $number) {
            $this->createMovement(
                $store,
                $product,
                $owner,
                ['notes' => sprintf('Movement record %02d', $number)],
            );
        }

        $this->actingAs($owner);

        $component = Volt::test('pages.inventory.movements.index');

        // First page: records 12 through 03.
        $component
            ->assertSee('Movement record 12')
            ->assertSee('Movement record 03')
            ->assertDontSee('Movement record 02')
            ->assertDontSee('Movement record 01')
            ->assertSee('dusk="nextPage.before"', false);

        // Second page: records 02 and 01.
        $component
            ->call('nextPage')
            ->assertSee('Movement record 02')
            ->assertSee('Movement record 01')
            ->assertDontSee('Movement record 12');
    }

    public function test_reset_filters_clears_all_filter_values(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $this->actingAs($owner);

        Volt::test('pages.inventory.movements.index')
            ->set('search', 'Test')
            ->set('movementType', 'adjustment_in')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-20')
            ->call('resetFilters')
            ->assertSet('search', '')
            ->assertSet('movementType', '')
            ->assertSet('dateFrom', '')
            ->assertSet('dateTo', '');
    }
}
