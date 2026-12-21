<?php

namespace Tests\Feature\Procurement;

use App\Models\Purchase;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PurchaseManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createStore(
        string $name = 'Toko Testing',
        string $code = 'TOKO-TEST',
    ): Store {
        return Store::create([
            'name' => $name,
            'code' => $code,
            'is_active' => true,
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

    private function createPurchase(
        Store $store,
        User $user,
        array $attributes = [],
    ): Purchase {
        $supplier = Supplier::create([
            'name' => 'PT Supplier Testing',
            'is_active' => true,
        ]);

        return Purchase::factory()->create(array_merge([
            'store_id' => $store->id,
            'supplier_id' => $supplier->id,
            'user_id' => $user->id,
            'purchase_number' => 'PO-'.fake()->unique()->numerify('########'),
            'purchase_date' => now()->toDateString(),
            'status' => 'draft',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'total_amount' => 100000,
        ], $attributes));
    }

    public function test_owner_can_access_purchase_list(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createPurchase($store, $owner, [
            'purchase_number' => 'PO-OWNER-001',
        ]);

        $response = $this->actingAs($owner)
            ->get(route('procurement.purchases.index'));

        $response->assertOk();
        $response->assertSee('Purchase Orders');
        $response->assertSee('PO-OWNER-001');
    }

    public function test_admin_can_access_purchase_list(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $response = $this->actingAs($admin)
            ->get(route('procurement.purchases.index'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_purchase_list(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $response = $this->actingAs($cashier)
            ->get(route('procurement.purchases.index'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_purchase_list(): void
    {
        $response = $this->get(route('procurement.purchases.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_purchase_list_only_shows_purchases_from_current_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);
        $ownerB = $this->createUserWithRole('owner', $storeB);

        $this->createPurchase($storeA, $ownerA, [
            'purchase_number' => 'PO-STORE-A',
        ]);

        $this->createPurchase($storeB, $ownerB, [
            'purchase_number' => 'PO-STORE-B',
        ]);

        $response = $this->actingAs($ownerA)
            ->get(route('procurement.purchases.index'));

        $response->assertOk();
        $response->assertSee('PO-STORE-A');
        $response->assertDontSee('PO-STORE-B');
    }

    public function test_owner_can_access_purchase_detail(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'purchase_number' => 'PO-DETAIL-001',
        ]);

        $response = $this->actingAs($owner)
            ->get(route('procurement.purchases.show', $purchase->id));

        $response->assertOk();
        $response->assertSee('PO-DETAIL-001');
        $response->assertSee('PT Supplier Testing');
    }

    public function test_admin_can_access_purchase_detail(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $purchase = $this->createPurchase($store, $admin);

        $response = $this->actingAs($admin)
            ->get(route('procurement.purchases.show', $purchase->id));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_purchase_detail(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $purchase = $this->createPurchase($store, $cashier);

        $response = $this->actingAs($cashier)
            ->get(route('procurement.purchases.show', $purchase->id));

        $response->assertForbidden();
    }

    public function test_user_cannot_access_purchase_from_another_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);
        $ownerB = $this->createUserWithRole('owner', $storeB);

        $purchase = $this->createPurchase($storeB, $ownerB, [
            'purchase_number' => 'PO-PRIVATE-001',
        ]);

        $response = $this->actingAs($ownerA)
            ->get(route('procurement.purchases.show', $purchase->id));

        $response->assertNotFound();
    }

    public function test_purchase_list_can_search_purchase_number(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createPurchase($store, $owner, [
            'purchase_number' => 'PO-SEARCH-001',
        ]);

        $this->createPurchase($store, $owner, [
            'purchase_number' => 'PO-OTHER-002',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.index')
            ->set('search', 'SEARCH-001')
            ->assertSee('PO-SEARCH-001')
            ->assertDontSee('PO-OTHER-002');
    }

    public function test_purchase_list_can_filter_by_status(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createPurchase($store, $owner, [
            'purchase_number' => 'PO-DRAFT-001',
            'status' => 'draft',
        ]);

        $this->createPurchase($store, $owner, [
            'purchase_number' => 'PO-ORDERED-002',
            'status' => 'ordered',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.index')
            ->set('status', 'draft')
            ->assertSee('PO-DRAFT-001')
            ->assertDontSee('PO-ORDERED-002');
    }

    public function test_purchase_list_can_filter_by_purchase_date(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createPurchase($store, $owner, [
            'purchase_number' => 'PO-DATE-MATCH',
            'purchase_date' => '2026-12-10',
        ]);

        $this->createPurchase($store, $owner, [
            'purchase_number' => 'PO-DATE-OTHER',
            'purchase_date' => '2026-12-15',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.index')
            ->set('dateFrom', '2026-12-10')
            ->set('dateTo', '2026-12-10')
            ->assertSee('PO-DATE-MATCH')
            ->assertDontSee('PO-DATE-OTHER');
    }

    public function test_purchase_list_rejects_invalid_status_filter(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createPurchase($store, $owner);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.index')
            ->set('status', 'invalid-status')
            ->assertSet('status', '');
    }
}
