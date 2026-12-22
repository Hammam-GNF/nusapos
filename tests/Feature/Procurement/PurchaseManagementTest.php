<?php

namespace Tests\Feature\Procurement;

use App\Models\GoodsReceipt;
use App\Models\Product;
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

    private function createPurchaseWithItem(
        Store $store,
        User $user,
        array $purchaseAttributes = [],
        array $itemAttributes = [],
    ): array {
        $purchase = $this->createPurchase(
            $store,
            $user,
            $purchaseAttributes,
        );

        $product = Product::factory()->create([
            'name' => 'Produk Awal',
            'sku' => 'SKU-AWAL-001',
            'purchase_price' => 8000,
            'is_active' => true,
        ]);

        $purchase->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit_name' => $product->unit->name,
            'unit_abbreviation' => $product->unit->abbreviation,
            'quantity' => 2,
            'unit_cost' => 8000,
            'subtotal' => 16000,
            ...$itemAttributes,
        ]);

        return [$purchase, $product];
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

    public function test_owner_can_access_purchase_create_page(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $response = $this->actingAs($owner)
            ->get(route('procurement.purchases.create'));

        $response->assertOk();
        $response->assertSee('Create Purchase Order');
        $response->assertSee('Purchase Information');
        $response->assertSee('Purchase Items');
    }

    public function test_admin_can_access_purchase_create_page(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $response = $this->actingAs($admin)
            ->get(route('procurement.purchases.create'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_purchase_create_page(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $response = $this->actingAs($cashier)
            ->get(route('procurement.purchases.create'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_purchase_create_page(): void
    {
        $response = $this->get(route('procurement.purchases.create'));

        $response->assertRedirect(route('login'));
    }

    public function test_owner_can_create_purchase_order(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $supplier = Supplier::factory()->create([
            'name' => 'PT Supplier Create',
            'is_active' => true,
        ]);

        $product = Product::factory()->create([
            'name' => 'Mineral Water 600ml',
            'sku' => 'SKU-CREATE-001',
            'purchase_price' => 8000,
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.create')
            ->set('supplier_id', (string) $supplier->id)
            ->set('purchase_date', '2026-12-22')
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '2',
                    'unit_cost' => '8000',
                ],
            ])
            ->set('discount_amount', '1000')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('purchases', [
            'store_id' => $store->id,
            'supplier_id' => $supplier->id,
            'user_id' => $owner->id,
            'purchase_date' => '2026-12-22 00:00:00',
            'status' => 'draft',
            'subtotal' => 16000,
            'discount_amount' => 1000,
            'total_amount' => 15000,
        ]);

        $purchase = Purchase::query()
            ->where('store_id', $store->id)
            ->where('supplier_id', $supplier->id)
            ->firstOrFail();

        $this->assertStringStartsWith(
            'PO-'.now()->format('Ymd').'-',
            $purchase->purchase_number
        );

        $this->assertDatabaseHas('purchase_items', [
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'product_name' => 'Mineral Water 600ml',
            'sku' => 'SKU-CREATE-001',
            'unit_name' => $product->unit->name,
            'unit_abbreviation' => $product->unit->abbreviation,
            'quantity' => 2,
            'unit_cost' => 8000,
            'subtotal' => 16000,
        ]);
    }

    public function test_purchase_order_totals_are_calculated_correctly(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $supplier = Supplier::factory()->create();

        $productA = Product::factory()->create([
            'purchase_price' => 8000,
        ]);

        $productB = Product::factory()->create([
            'purchase_price' => 13000,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.create')
            ->set('supplier_id', (string) $supplier->id)
            ->set('purchase_date', '2026-12-22')
            ->set('items', [
                [
                    'product_id' => (string) $productA->id,
                    'quantity' => '2.5',
                    'unit_cost' => '8000',
                ],
                [
                    'product_id' => (string) $productB->id,
                    'quantity' => '1',
                    'unit_cost' => '13000',
                ],
            ])
            ->set('discount_amount', '3000')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $purchase = Purchase::query()
            ->where('store_id', $store->id)
            ->firstOrFail();

        $this->assertSame(33000, $purchase->subtotal);
        $this->assertSame(3000, $purchase->discount_amount);
        $this->assertSame(30000, $purchase->total_amount);

        $this->assertDatabaseHas('purchase_items', [
            'purchase_id' => $purchase->id,
            'product_id' => $productA->id,
            'quantity' => 2.5,
            'subtotal' => 20000,
        ]);

        $this->assertDatabaseHas('purchase_items', [
            'purchase_id' => $purchase->id,
            'product_id' => $productB->id,
            'quantity' => 1,
            'subtotal' => 13000,
        ]);
    }

    public function test_purchase_order_does_not_change_product_master_price(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $supplier = Supplier::factory()->create();

        $product = Product::factory()->create([
            'purchase_price' => 8000,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.create')
            ->set('supplier_id', (string) $supplier->id)
            ->set('purchase_date', '2026-12-22')
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '2',
                    'unit_cost' => '9500',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'purchase_price' => 8000,
        ]);

        $this->assertDatabaseHas('purchase_items', [
            'product_id' => $product->id,
            'unit_cost' => 9500,
            'subtotal' => 19000,
        ]);
    }

    public function test_inactive_supplier_cannot_be_used_for_purchase_order(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $supplier = Supplier::factory()->create([
            'is_active' => false,
        ]);

        $product = Product::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.create')
            ->set('supplier_id', (string) $supplier->id)
            ->set('purchase_date', '2026-12-22')
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '1',
                    'unit_cost' => '8000',
                ],
            ])
            ->call('save')
            ->assertHasErrors(['supplier_id']);

        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_inactive_product_cannot_be_added_to_purchase_order(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $supplier = Supplier::factory()->create();

        $product = Product::factory()->create([
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.create')
            ->set('supplier_id', (string) $supplier->id)
            ->set('purchase_date', '2026-12-22')
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '1',
                    'unit_cost' => '8000',
                ],
            ])
            ->call('save')
            ->assertHasErrors(['items.0.product_id']);

        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_duplicate_products_are_rejected_in_purchase_order(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.create')
            ->set('supplier_id', (string) $supplier->id)
            ->set('purchase_date', '2026-12-22')
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '1',
                    'unit_cost' => '8000',
                ],
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '2',
                    'unit_cost' => '8000',
                ],
            ])
            ->call('save')
            ->assertHasErrors(['items.1.product_id']);

        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_discount_cannot_exceed_purchase_subtotal(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.create')
            ->set('supplier_id', (string) $supplier->id)
            ->set('purchase_date', '2026-12-22')
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '1',
                    'unit_cost' => '8000',
                ],
            ])
            ->set('discount_amount', '9000')
            ->call('save')
            ->assertHasErrors(['discount_amount']);

        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_purchase_order_is_created_for_authenticated_users_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);

        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create();

        $this->actingAs($ownerA);

        Volt::test('pages.procurement.purchases.create')
            ->set('supplier_id', (string) $supplier->id)
            ->set('purchase_date', '2026-12-22')
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '1',
                    'unit_cost' => '8000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchases', [
            'store_id' => $storeA->id,
            'user_id' => $ownerA->id,
        ]);

        $this->assertDatabaseMissing('purchases', [
            'store_id' => $storeB->id,
            'user_id' => $ownerA->id,
        ]);
    }

    public function test_owner_can_mark_draft_purchase_order_as_ordered(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'status' => 'draft',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.show', [
            'purchase' => $purchase,
        ])
            ->call('markAsOrdered')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'ordered',
        ]);
    }

    public function test_admin_can_mark_draft_purchase_order_as_ordered(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $purchase = $this->createPurchase($store, $admin, [
            'status' => 'draft',
        ]);

        $this->actingAs($admin);

        Volt::test('pages.procurement.purchases.show', [
            'purchase' => $purchase,
        ])
            ->call('markAsOrdered')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'ordered',
        ]);
    }

    public function test_cashier_cannot_mark_purchase_order_as_ordered(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $purchase = $this->createPurchase($store, $cashier, [
            'status' => 'draft',
        ]);

        $this->actingAs($cashier);

        Volt::test('pages.procurement.purchases.show', [
            'purchase' => $purchase,
        ])
            ->call('markAsOrdered')
            ->assertForbidden();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'draft',
        ]);
    }

    public function test_non_draft_purchase_order_cannot_be_marked_as_ordered(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'status' => 'ordered',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.show', [
            'purchase' => $purchase,
        ])
            ->call('markAsOrdered')
            ->assertHasErrors(['purchase']);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'ordered',
        ]);
    }

    public function test_owner_can_cancel_draft_purchase_order(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'status' => 'draft',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.show', [
            'purchase' => $purchase,
        ])
            ->call('cancelPurchaseOrder')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_owner_can_cancel_ordered_purchase_order_without_receipts(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'status' => 'ordered',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.show', [
            'purchase' => $purchase,
        ])
            ->call('cancelPurchaseOrder')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_purchase_order_with_goods_receipt_cannot_be_cancelled(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'status' => 'ordered',
        ]);

        GoodsReceipt::factory()->create([
            'purchase_id' => $purchase->id,
            'user_id' => $owner->id,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.show', [
            'purchase' => $purchase,
        ])
            ->call('cancelPurchaseOrder')
            ->assertHasErrors(['purchase']);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'ordered',
        ]);
    }

    public function test_partially_received_purchase_order_cannot_be_cancelled(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'status' => 'partially_received',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.show', [
            'purchase' => $purchase,
        ])
            ->call('cancelPurchaseOrder')
            ->assertHasErrors(['purchase']);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'partially_received',
        ]);
    }

    public function test_received_purchase_order_cannot_be_cancelled(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'status' => 'received',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.show', [
            'purchase' => $purchase,
        ])
            ->call('cancelPurchaseOrder')
            ->assertHasErrors(['purchase']);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'received',
        ]);
    }

    public function test_cancelled_purchase_order_cannot_be_cancelled_again(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'status' => 'cancelled',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.show', [
            'purchase' => $purchase,
        ])
            ->call('cancelPurchaseOrder')
            ->assertHasErrors(['purchase']);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_owner_can_access_draft_purchase_edit_page(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner);

        $response = $this->actingAs($owner)
            ->get(route('procurement.purchases.edit', $purchase->id));

        $response->assertOk();
        $response->assertSee('Edit Purchase Order');
    }

    public function test_admin_can_access_draft_purchase_edit_page(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $purchase = $this->createPurchase($store, $admin);

        $response = $this->actingAs($admin)
            ->get(route('procurement.purchases.edit', $purchase->id));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_purchase_edit_page(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $purchase = $this->createPurchase($store, $cashier);

        $response = $this->actingAs($cashier)
            ->get(route('procurement.purchases.edit', $purchase->id));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_purchase_edit_page(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner);

        $response = $this->get(
            route('procurement.purchases.edit', $purchase->id)
        );

        $response->assertRedirect(route('login'));
    }

    public function test_user_cannot_access_purchase_edit_page_from_another_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);
        $ownerB = $this->createUserWithRole('owner', $storeB);

        $purchase = $this->createPurchase($storeB, $ownerB);

        $response = $this->actingAs($ownerA)
            ->get(route('procurement.purchases.edit', $purchase->id));

        $response->assertNotFound();
    }

    public function test_non_draft_purchase_cannot_access_edit_page(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'status' => 'ordered',
        ]);

        $response = $this->actingAs($owner)
            ->get(route('procurement.purchases.edit', $purchase->id));

        $response->assertForbidden();
    }

    public function test_owner_can_update_draft_purchase_order(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $oldProduct] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $supplier = Supplier::factory()->create([
            'name' => 'PT Supplier Baru',
            'is_active' => true,
        ]);

        $newProduct = Product::factory()->create([
            'name' => 'Produk Baru',
            'sku' => 'SKU-BARU-001',
            'purchase_price' => 12000,
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('supplier_id', (string) $supplier->id)
            ->set('purchase_date', '2026-12-22')
            ->set('notes', 'Catatan pembelian diperbarui')
            ->set('discount_amount', '2000')
            ->set('items', [
                [
                    'product_id' => (string) $newProduct->id,
                    'quantity' => '3',
                    'unit_cost' => '12000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-12-22 00:00:00',
            'notes' => 'Catatan pembelian diperbarui',
            'status' => 'draft',
            'subtotal' => 36000,
            'discount_amount' => 2000,
            'total_amount' => 34000,
        ]);

        $this->assertDatabaseMissing('purchase_items', [
            'purchase_id' => $purchase->id,
            'product_id' => $oldProduct->id,
        ]);

        $this->assertDatabaseHas('purchase_items', [
            'purchase_id' => $purchase->id,
            'product_id' => $newProduct->id,
            'product_name' => 'Produk Baru',
            'sku' => 'SKU-BARU-001',
            'quantity' => 3,
            'unit_cost' => 12000,
            'subtotal' => 36000,
        ]);
    }

    public function test_admin_can_update_draft_purchase_order(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $admin,
        );

        $supplier = Supplier::factory()->create();

        $product = Product::factory()->create([
            'purchase_price' => 9000,
        ]);

        $this->actingAs($admin);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('supplier_id', (string) $supplier->id)
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '2',
                    'unit_cost' => '9000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'supplier_id' => $supplier->id,
            'subtotal' => 18000,
            'total_amount' => 18000,
        ]);
    }

    public function test_purchase_identity_remains_unchanged_after_edit(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner, [
            'purchase_number' => 'PO-IDENTITY-001',
        ]);

        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('supplier_id', (string) $supplier->id)
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '1',
                    'unit_cost' => '8000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'purchase_number' => 'PO-IDENTITY-001',
            'store_id' => $store->id,
            'user_id' => $owner->id,
        ]);
    }

    public function test_inactive_supplier_cannot_be_used_when_updating_purchase_order(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $inactiveSupplier = Supplier::factory()->create([
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('supplier_id', (string) $inactiveSupplier->id)
            ->call('save')
            ->assertHasErrors(['supplier_id']);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'draft',
        ]);
    }

    public function test_inactive_product_cannot_be_used_when_updating_purchase_order(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $inactiveProduct = Product::factory()->create([
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('items', [
                [
                    'product_id' => (string) $inactiveProduct->id,
                    'quantity' => '1',
                    'unit_cost' => '8000',
                ],
            ])
            ->call('save')
            ->assertHasErrors(['items.0.product_id']);
    }

    public function test_duplicate_products_are_rejected_when_updating_purchase_order(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $product = Product::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '1',
                    'unit_cost' => '8000',
                ],
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '2',
                    'unit_cost' => '8000',
                ],
            ])
            ->call('save')
            ->assertHasErrors(['items.1.product_id']);
    }

    public function test_discount_cannot_exceed_subtotal_when_updating_purchase_order(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('discount_amount', '999999')
            ->call('save')
            ->assertHasErrors(['discount_amount']);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'subtotal' => 100000,
        ]);
    }

    public function test_purchase_order_requires_at_least_one_item_when_updating(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('items', [])
            ->call('save')
            ->assertHasErrors(['items']);

        $this->assertDatabaseCount('purchase_items', 1);
    }

    public function test_purchase_order_cannot_have_more_than_fifty_items_when_updating(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $items = [];

        for ($index = 1; $index <= 51; $index++) {
            $product = Product::factory()->create();

            $items[] = [
                'product_id' => (string) $product->id,
                'quantity' => '1',
                'unit_cost' => '8000',
            ];
        }

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('items', $items)
            ->call('save')
            ->assertHasErrors(['items']);

        $this->assertDatabaseCount('purchase_items', 1);
    }

    public function test_purchase_order_with_goods_receipt_cannot_be_updated(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        GoodsReceipt::factory()->create([
            'purchase_id' => $purchase->id,
            'user_id' => $owner->id,
        ]);

        $supplier = Supplier::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('supplier_id', (string) $supplier->id)
            ->call('save')
            ->assertHasErrors(['purchase']);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'draft',
        ]);
    }

    public function test_purchase_cannot_be_updated_if_status_changes_after_edit_page_is_opened(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $supplier = Supplier::factory()->create();

        $this->actingAs($owner);

        $component = Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ]);

        Purchase::query()
            ->whereKey($purchase->id)
            ->update([
                'status' => 'ordered',
            ]);

        $component
            ->set('supplier_id', (string) $supplier->id)
            ->call('save')
            ->assertHasErrors(['purchase']);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'ordered',
        ]);
    }

    public function test_purchase_edit_does_not_change_product_master_purchase_price(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $product = Product::factory()->create([
            'purchase_price' => 8000,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.purchases.edit', [
            'purchase' => $purchase,
        ])
            ->set('items', [
                [
                    'product_id' => (string) $product->id,
                    'quantity' => '2',
                    'unit_cost' => '12000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'purchase_price' => 8000,
        ]);

        $this->assertDatabaseHas('purchase_items', [
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'unit_cost' => 12000,
            'subtotal' => 24000,
        ]);
    }
}
