<?php

namespace Tests\Feature\Procurement;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class GoodsReceiptCreationTest extends TestCase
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
            'subtotal' => 30000,
            'discount_amount' => 0,
            'total_amount' => 30000,
        ], $attributes));
    }

    private function createPurchaseItem(
        Purchase $purchase,
        array $attributes = [],
    ): PurchaseItem {
        $product = Product::factory()->create([
            'name' => 'Mineral Water 600ml',
            'sku' => 'SKU-'.fake()->unique()->numerify('########'),
            'purchase_price' => 8000,
            'is_active' => true,
        ]);

        return $purchase->items()->create(array_merge([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit_name' => $product->unit->name,
            'unit_abbreviation' => $product->unit->abbreviation,
            'quantity' => 3,
            'unit_cost' => 10000,
            'subtotal' => 30000,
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

        $purchaseItem = $this->createPurchaseItem(
            $purchase,
            $itemAttributes,
        );

        return [$purchase, $purchaseItem];
    }

    private function receivingItems(
        PurchaseItem $purchaseItem,
        string $quantity,
        string $unitCost = '10000',
    ): array {
        return [
            [
                'purchase_item_id' => (string) $purchaseItem->id,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
            ],
        ];
    }

    public function test_owner_can_access_goods_receipt_creation_page(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $response = $this->actingAs($owner)
            ->get(route('procurement.purchases.receive', $purchase->id));

        $response->assertOk();
        $response->assertSee('Create Goods Receipt');
        $response->assertSee('Purchase Order Information');
        $response->assertSee('Receiving Items');
        $response->assertSee($purchase->purchase_number);
    }

    public function test_admin_can_access_goods_receipt_creation_page(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $admin,
        );

        $response = $this->actingAs($admin)
            ->get(route('procurement.purchases.receive', $purchase->id));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_goods_receipt_creation_page(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole('cashier', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $cashier,
        );

        $response = $this->actingAs($cashier)
            ->get(route('procurement.purchases.receive', $purchase->id));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_goods_receipt_creation_page(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $response = $this->get(
            route('procurement.purchases.receive', $purchase->id)
        );

        $response->assertRedirect(route('login'));
    }

    public function test_user_cannot_access_goods_receipt_for_another_store(): void
    {
        $storeA = $this->createStore('Toko A', 'TOKO-A');
        $storeB = $this->createStore('Toko B', 'TOKO-B');

        $ownerA = $this->createUserWithRole('owner', $storeA);
        $ownerB = $this->createUserWithRole('owner', $storeB);

        [$purchase] = $this->createPurchaseWithItem(
            $storeB,
            $ownerB,
        );

        $response = $this->actingAs($ownerA)
            ->get(route('procurement.purchases.receive', $purchase->id));

        $response->assertNotFound();
    }

    public function test_draft_purchase_order_cannot_receive_goods(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
            ['status' => 'draft'],
        );

        $response = $this->actingAs($owner)
            ->get(route('procurement.purchases.receive', $purchase->id));

        $response->assertForbidden();
    }

    public function test_received_purchase_order_cannot_receive_goods_again(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
            ['status' => 'received'],
        );

        $response = $this->actingAs($owner)
            ->get(route('procurement.purchases.receive', $purchase->id));

        $response->assertForbidden();
    }

    public function test_cancelled_purchase_order_cannot_receive_goods(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
            ['status' => 'cancelled'],
        );

        $response = $this->actingAs($owner)
            ->get(route('procurement.purchases.receive', $purchase->id));

        $response->assertForbidden();
    }

    public function test_owner_can_create_goods_receipt(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('received_date', '2026-12-22')
            ->set('notes', 'Barang diterima dalam kondisi baik.')
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '2',
                '11000',
            ))
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $goodsReceipt = GoodsReceipt::query()
            ->where('purchase_id', $purchase->id)
            ->firstOrFail();

        $this->assertStringStartsWith(
            'GR-'.now()->format('Ymd').'-',
            $goodsReceipt->receipt_number,
        );

        $this->assertSame($owner->id, $goodsReceipt->user_id);

        $this->assertDatabaseHas('goods_receipts', [
            'id' => $goodsReceipt->id,
            'purchase_id' => $purchase->id,
            'user_id' => $owner->id,
            'received_date' => '2026-12-22 00:00:00',
            'notes' => 'Barang diterima dalam kondisi baik.',
        ]);

        $this->assertDatabaseHas('goods_receipt_items', [
            'goods_receipt_id' => $goodsReceipt->id,
            'purchase_item_id' => $purchaseItem->id,
            'quantity' => 2,
            'unit_cost' => 11000,
            'subtotal' => 22000,
        ]);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'partially_received',
        ]);
    }

    public function test_admin_can_create_goods_receipt(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole('admin', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $admin,
        );

        $this->actingAs($admin);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('received_date', '2026-12-22')
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '1',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('goods_receipts', [
            'purchase_id' => $purchase->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_goods_receipt_saves_actual_unit_cost_instead_of_purchase_order_cost(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['unit_cost' => 10000],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '2',
                '12500',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('goods_receipt_items', [
            'purchase_item_id' => $purchaseItem->id,
            'quantity' => 2,
            'unit_cost' => 12500,
            'subtotal' => 25000,
        ]);

        $this->assertDatabaseHas('purchase_items', [
            'id' => $purchaseItem->id,
            'unit_cost' => 10000,
        ]);
    }

    public function test_partial_receiving_updates_purchase_status_to_partially_received(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['quantity' => 5],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '2',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'partially_received',
        ]);
    }

    public function test_full_receiving_updates_purchase_status_to_received(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['quantity' => 3],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '3',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'received',
        ]);
    }

    public function test_purchase_can_have_multiple_partial_goods_receipts(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['quantity' => 5],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '2',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $purchase->refresh();

        $this->assertSame('partially_received', $purchase->status);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '1',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            2,
            GoodsReceipt::query()
                ->where('purchase_id', $purchase->id)
                ->count()
        );

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'partially_received',
        ]);

        $totalReceived = \App\Models\GoodsReceiptItem::query()
            ->whereIn(
                'goods_receipt_id',
                GoodsReceipt::query()
                    ->where('purchase_id', $purchase->id)
                    ->select('id')
            )
            ->sum('quantity');

        $this->assertEquals(3, (float) $totalReceived);
    }

    public function test_last_partial_receipt_changes_purchase_status_to_received(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['quantity' => 5],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '2',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $purchase->refresh();

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '3',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'received',
        ]);

        $this->assertDatabaseCount('goods_receipts', 2);
    }

    public function test_receipt_cannot_exceed_outstanding_quantity(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['quantity' => 5],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '6',
            ))
            ->call('save')
            ->assertHasErrors(['items.0.quantity']);

        $this->assertDatabaseCount('goods_receipts', 0);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'ordered',
        ]);
    }

    public function test_receipt_cannot_exceed_outstanding_quantity_after_previous_receipt(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['quantity' => 5],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '3',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $purchase->refresh();

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '3',
            ))
            ->call('save')
            ->assertHasErrors(['items.0.quantity']);

        $this->assertDatabaseCount('goods_receipts', 1);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'status' => 'partially_received',
        ]);
    }

    public function test_purchase_item_from_another_purchase_order_is_rejected(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchaseA, $purchaseItemA] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        [$purchaseB, $purchaseItemB] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchaseA,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItemB,
                '1',
            ))
            ->call('save')
            ->assertHasErrors(['items.0.purchase_item_id']);

        $this->assertDatabaseCount('goods_receipts', 0);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchaseA->id,
            'status' => 'ordered',
        ]);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchaseB->id,
            'status' => 'ordered',
        ]);
    }

    public function test_goods_receipt_requires_at_least_one_received_item(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', [
                [
                    'purchase_item_id' => (string) $purchaseItem->id,
                    'quantity' => '',
                    'unit_cost' => '10000',
                ],
            ])
            ->call('save')
            ->assertHasErrors(['items']);

        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_goods_receipt_rejects_empty_items_array(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', [])
            ->call('save')
            ->assertHasErrors(['items']);

        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_zero_actual_unit_cost_is_allowed(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '2',
                '0',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('goods_receipt_items', [
            'purchase_item_id' => $purchaseItem->id,
            'quantity' => 2,
            'unit_cost' => 0,
            'subtotal' => 0,
        ]);
    }

    public function test_fractional_quantity_and_subtotal_are_calculated_correctly(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['quantity' => 1],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '0.333',
                '10002',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('goods_receipt_items', [
            'purchase_item_id' => $purchaseItem->id,
            'quantity' => 0.333,
            'unit_cost' => 10002,
            'subtotal' => 3331,
        ]);
    }

    public function test_increasing_fractional_receiving_quantity_uses_dot_decimal_format(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['quantity' => 3],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '1.5',
            ))
            ->call('adjustReceivingQuantity', 0, 1)
            ->assertHasNoErrors()
            ->assertSet('items.0.quantity', '2.5');
    }

    public function test_decreasing_fractional_receiving_quantity_uses_dot_decimal_format(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['quantity' => 3],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '1.5',
            ))
            ->call('adjustReceivingQuantity', 0, -1)
            ->assertHasNoErrors()
            ->assertSet('items.0.quantity', '0.5');
    }

    public function test_received_date_is_required(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('received_date', '')
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '1',
            ))
            ->call('save')
            ->assertHasErrors(['received_date']);

        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_invalid_received_date_is_rejected(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('received_date', '22-12-2026')
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '1',
            ))
            ->call('save')
            ->assertHasErrors(['received_date']);

        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_notes_cannot_exceed_maximum_length(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('notes', str_repeat('A', 5001))
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '1',
            ))
            ->call('save')
            ->assertHasErrors(['notes']);

        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_receiving_quantity_must_be_greater_than_zero(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '0',
            ))
            ->call('save')
            ->assertHasErrors(['items.0.quantity']);

        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_receiving_quantity_supports_at_most_three_decimal_places(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            ['quantity' => 1],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '0.1234',
            ))
            ->call('save')
            ->assertHasErrors(['items.0.quantity']);

        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_negative_actual_unit_cost_is_rejected(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '1',
                '-100',
            ))
            ->call('save')
            ->assertHasErrors(['items.0.unit_cost']);

        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_goods_receipt_does_not_change_product_master_purchase_price(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
        );

        $originalPurchasePrice = $purchaseItem->product->purchase_price;

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '2',
                '15000',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $purchaseItem->product_id,
            'purchase_price' => $originalPurchasePrice,
        ]);
    }

    public function test_goods_receipt_does_not_modify_purchase_item_quantity_or_cost(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        [$purchase, $purchaseItem] = $this->createPurchaseWithItem(
            $store,
            $owner,
            [],
            [
                'quantity' => 5,
                'unit_cost' => 10000,
                'subtotal' => 50000,
            ],
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('items', $this->receivingItems(
                $purchaseItem,
                '2',
                '12000',
            ))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('purchase_items', [
            'id' => $purchaseItem->id,
            'quantity' => 5,
            'unit_cost' => 10000,
            'subtotal' => 50000,
        ]);
    }
}
