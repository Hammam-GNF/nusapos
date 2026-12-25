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
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Tests\TestCase;

class GoodsReceiptManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createStore(
        string $name = 'Toko Testing',
        string $code = 'TOKO-TEST',
        bool $isActive = true,
    ): Store {
        return Store::create([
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

    private function createPurchase(
        Store $store,
        User $user,
        array $attributes = [],
    ): Purchase {
        $supplier = Supplier::factory()->create([
            'name' => 'PT Supplier Testing',
            'is_active' => true,
        ]);

        return Purchase::factory()->create(array_merge([
            'store_id' => $store->id,
            'supplier_id' => $supplier->id,
            'user_id' => $user->id,
            'purchase_number' => 'PO-'.fake()->unique()->numerify('########'),
            'purchase_date' => now()->toDateString(),
            'status' => 'ordered',
            'subtotal' => 16000,
            'discount_amount' => 0,
            'total_amount' => 16000,
        ], $attributes));
    }

    private function createGoodsReceipt(
        Purchase $purchase,
        User $receiver,
        array $receiptAttributes = [],
        array $itemAttributes = [],
    ): GoodsReceipt {
        $sku = 'SKU-GR-'.Str::upper(Str::random(10));

        $product = Product::factory()->create([
            'name' => 'Mineral Water 600ml',
            'sku' => $sku,
            'is_active' => true,
        ]);

        $purchaseItem = $purchase->items()->create([
            'product_id' => $product->id,
            'product_name' => 'Mineral Water 600ml',
            'sku' => $sku,
            'unit_name' => $product->unit->name,
            'unit_abbreviation' => $product->unit->abbreviation,
            'quantity' => 2,
            'unit_cost' => 8000,
            'subtotal' => 16000,
        ]);

        $goodsReceipt = GoodsReceipt::factory()->create(array_merge([
            'purchase_id' => $purchase->id,
            'user_id' => $receiver->id,
            'receipt_number' => 'GR-'.fake()->unique()->numerify('########'),
            'received_date' => now()->toDateString(),
            'notes' => 'Penerimaan barang testing',
        ], $receiptAttributes));

        $quantity = $itemAttributes['quantity'] ?? 2;
        $unitCost = $itemAttributes['unit_cost'] ?? 8000;

        $goodsReceipt->items()->create(array_merge([
            'purchase_item_id' => $purchaseItem->id,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'subtotal' => (int) round($quantity * $unitCost),
        ], $itemAttributes));

        return $goodsReceipt;
    }

    public function test_owner_can_access_goods_receipt_list(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner);

        $goodsReceipt = $this->createGoodsReceipt(
            $purchase,
            $owner,
            [
                'receipt_number' => 'GR-OWNER-001',
            ],
        );

        $response = $this->actingAs($owner)
            ->get(route('procurement.goods-receipts.index'));

        $response->assertOk();
        $response->assertSee('Goods Receipt Management');
        $response->assertSee('GR-OWNER-001');
        $response->assertSee($purchase->purchase_number);
    }

    public function test_admin_can_access_goods_receipt_list(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $response = $this->actingAs($admin)
            ->get(route('procurement.goods-receipts.index'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_goods_receipt_list(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $response = $this->actingAs($cashier)
            ->get(route('procurement.goods-receipts.index'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_goods_receipt_list(): void
    {
        $response = $this->get(route('procurement.goods-receipts.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_goods_receipt_list_only_shows_receipts_from_current_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);
        $ownerB = $this->createUserWithRole('owner', $storeB);

        $purchaseA = $this->createPurchase($storeA, $ownerA);
        $purchaseB = $this->createPurchase($storeB, $ownerB);

        $this->createGoodsReceipt(
            $purchaseA,
            $ownerA,
            ['receipt_number' => 'GR-STORE-A'],
        );

        $this->createGoodsReceipt(
            $purchaseB,
            $ownerB,
            ['receipt_number' => 'GR-STORE-B'],
        );

        $response = $this->actingAs($ownerA)
            ->get(route('procurement.goods-receipts.index'));

        $response->assertOk();
        $response->assertSee('GR-STORE-A');
        $response->assertDontSee('GR-STORE-B');
    }

    public function test_goods_receipt_list_can_search_receipt_number(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner);

        $this->createGoodsReceipt(
            $purchase,
            $owner,
            ['receipt_number' => 'GR-SEARCH-001'],
        );

        $this->createGoodsReceipt(
            $purchase,
            $owner,
            ['receipt_number' => 'GR-OTHER-002'],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.index')
            ->set('search', 'SEARCH-001')
            ->assertSee('GR-SEARCH-001')
            ->assertDontSee('GR-OTHER-002');
    }

    public function test_goods_receipt_list_can_search_purchase_order_number(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchaseA = $this->createPurchase(
            $store,
            $owner,
            ['purchase_number' => 'PO-SEARCH-001'],
        );

        $purchaseB = $this->createPurchase(
            $store,
            $owner,
            ['purchase_number' => 'PO-OTHER-002'],
        );

        $this->createGoodsReceipt(
            $purchaseA,
            $owner,
            ['receipt_number' => 'GR-001'],
        );

        $this->createGoodsReceipt(
            $purchaseB,
            $owner,
            ['receipt_number' => 'GR-002'],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.index')
            ->set('search', 'PO-SEARCH-001')
            ->assertSee('GR-001')
            ->assertDontSee('GR-002');
    }

    public function test_goods_receipt_list_can_search_supplier_name(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $supplierA = Supplier::factory()->create([
            'name' => 'Supplier Sumber Makmur',
        ]);

        $supplierB = Supplier::factory()->create([
            'name' => 'Supplier Maju Jaya',
        ]);

        $purchaseA = Purchase::factory()->create([
            'store_id' => $store->id,
            'supplier_id' => $supplierA->id,
            'user_id' => $owner->id,
            'purchase_number' => 'PO-SUPPLIER-001',
            'status' => 'ordered',
        ]);

        $purchaseB = Purchase::factory()->create([
            'store_id' => $store->id,
            'supplier_id' => $supplierB->id,
            'user_id' => $owner->id,
            'purchase_number' => 'PO-SUPPLIER-002',
            'status' => 'ordered',
        ]);

        $this->createGoodsReceipt(
            $purchaseA,
            $owner,
            ['receipt_number' => 'GR-SUPPLIER-A'],
        );

        $this->createGoodsReceipt(
            $purchaseB,
            $owner,
            ['receipt_number' => 'GR-SUPPLIER-B'],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.index')
            ->set('search', 'Sumber Makmur')
            ->assertSee('GR-SUPPLIER-A')
            ->assertDontSee('GR-SUPPLIER-B');
    }

    public function test_goods_receipt_list_can_filter_by_received_date(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner);

        $this->createGoodsReceipt(
            $purchase,
            $owner,
            [
                'receipt_number' => 'GR-DATE-MATCH',
                'received_date' => '2026-12-10',
            ],
        );

        $this->createGoodsReceipt(
            $purchase,
            $owner,
            [
                'receipt_number' => 'GR-DATE-OTHER',
                'received_date' => '2026-12-15',
            ],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.index')
            ->set('dateFrom', '2026-12-10')
            ->set('dateTo', '2026-12-10')
            ->assertSee('GR-DATE-MATCH')
            ->assertDontSee('GR-DATE-OTHER');
    }

    public function test_owner_can_access_goods_receipt_detail(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase(
            $store,
            $owner,
            ['purchase_number' => 'PO-DETAIL-001'],
        );

        $goodsReceipt = $this->createGoodsReceipt(
            $purchase,
            $owner,
            [
                'receipt_number' => 'GR-DETAIL-001',
                'notes' => 'Barang diterima dalam kondisi baik.',
            ],
        );

        $response = $this->actingAs($owner)
            ->get(route('procurement.goods-receipts.show', $goodsReceipt->id));

        $response->assertOk();
        $response->assertSee('Goods Receipt Details');
        $response->assertSee('GR-DETAIL-001');
        $response->assertSee('PO-DETAIL-001');
        $response->assertSee('PT Supplier Testing');
        $response->assertSee('Barang diterima dalam kondisi baik.');
        $response->assertSee('Mineral Water 600ml');

        $goodsReceipt->load('items.purchaseItem');

        $response->assertSee(
            $goodsReceipt->items->first()->purchaseItem->sku
        );

        $response->assertSee('Immutable Document');
    }

    public function test_admin_can_access_goods_receipt_detail(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        $purchase = $this->createPurchase($store, $admin);

        $goodsReceipt = $this->createGoodsReceipt(
            $purchase,
            $admin,
        );

        $response = $this->actingAs($admin)
            ->get(route('procurement.goods-receipts.show', $goodsReceipt->id));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_goods_receipt_detail(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        $purchase = $this->createPurchase($store, $cashier);

        $goodsReceipt = $this->createGoodsReceipt(
            $purchase,
            $cashier,
        );

        $response = $this->actingAs($cashier)
            ->get(route('procurement.goods-receipts.show', $goodsReceipt->id));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_goods_receipt_detail(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $purchase = $this->createPurchase($store, $owner);

        $goodsReceipt = $this->createGoodsReceipt(
            $purchase,
            $owner,
        );

        $response = $this->get(
            route('procurement.goods-receipts.show', $goodsReceipt->id)
        );

        $response->assertRedirect(route('login'));
    }

    public function test_user_cannot_access_goods_receipt_from_another_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);
        $ownerB = $this->createUserWithRole('owner', $storeB);

        $purchase = $this->createPurchase($storeB, $ownerB);

        $goodsReceipt = $this->createGoodsReceipt(
            $purchase,
            $ownerB,
        );

        $response = $this->actingAs($ownerA)
            ->get(route('procurement.goods-receipts.show', $goodsReceipt->id));

        $response->assertNotFound();
    }

    public function test_owner_without_store_cannot_access_goods_receipt_list(): void
    {
        $role = Role::firstOrCreate(
            ['slug' => 'owner'],
            ['name' => 'Owner'],
        );

        $owner = User::factory()->create([
            'role_id' => $role->id,
            'store_id' => null,
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($owner)
            ->get(route('procurement.goods-receipts.index'));

        $response->assertForbidden();
    }

    public function test_owner_with_inactive_store_cannot_access_goods_receipt_list(): void
    {
        $store = $this->createStore(
            'Toko Nonaktif',
            'TOKO-NONAKTIF',
            false,
        );

        $owner = $this->createUserWithRole('owner', $store);

        $response = $this->actingAs($owner)
            ->get(route('procurement.goods-receipts.index'));

        $response->assertForbidden();
    }
}
