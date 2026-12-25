<?php

namespace Tests\Feature\Inventory;

use App\Models\GoodsReceipt;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\GoodsReceiptInventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Volt\Volt;
use RuntimeException;
use Tests\TestCase;

class GoodsReceiptInventoryIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function createStore(): Store
    {
        return Store::factory()->create();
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
        Product $product,
        array $itemAttributes = [],
    ): array {
        $supplier = Supplier::factory()->create([
            'is_active' => true,
        ]);

        $purchase = Purchase::factory()->create([
            'store_id' => $store->id,
            'supplier_id' => $supplier->id,
            'user_id' => $user->id,
            'status' => 'ordered',
            'subtotal' => 30000,
            'discount_amount' => 0,
            'total_amount' => 30000,
        ]);

        $purchaseItem = $purchase->items()->create(array_merge([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit_name' => $product->unit->name,
            'unit_abbreviation' => $product->unit->abbreviation,
            'quantity' => 3,
            'unit_cost' => 10000,
            'subtotal' => 30000,
        ], $itemAttributes));

        return [$purchase, $purchaseItem];
    }

    public function test_goods_receipt_creation_updates_inventory_and_records_stock_movement(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);
        $product = Product::factory()->create([
            'purchase_price' => 8000,
        ]);

        [$purchase, $purchaseItem] = $this->createPurchase(
            $store,
            $owner,
            $product,
        );

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('received_date', '2026-12-23')
            ->set('items', [
                [
                    'purchase_item_id' => (string) $purchaseItem->id,
                    'quantity' => '2.500',
                    'unit_cost' => '12000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $goodsReceipt = GoodsReceipt::query()
            ->where('purchase_id', $purchase->id)
            ->firstOrFail();

        $this->assertNotNull($goodsReceipt->inventory_processed_at);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => '2.500',
            'average_cost' => 12000,
        ]);

        $stock = InventoryStock::query()
            ->where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $owner->id,
            'movement_type' => 'purchase_in',
            'quantity' => '2.500',
            'stock_before' => '0.000',
            'stock_after' => '2.500',
            'reference_type' => GoodsReceipt::class,
            'reference_id' => $goodsReceipt->id,
        ]);

        $this->assertSame(
            1,
            StockMovement::query()
                ->where('reference_type', GoodsReceipt::class)
                ->where('reference_id', $goodsReceipt->id)
                ->count()
        );

        $this->assertSame(
            '2.500',
            $stock->refresh()->quantity
        );

        $this->assertSame(
            8000,
            $product->fresh()->purchase_price
        );

        $this->assertSame(
            10000,
            $purchaseItem->fresh()->unit_cost
        );
    }

    public function test_goods_receipt_updates_weighted_average_cost_correctly(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = Product::factory()->create();

        // Existing inventory:
        // 10 units × Rp10,000 = Rp100,000.
        InventoryStock::query()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => '10.000',
            'average_cost' => 10000,
        ]);

        [$purchase, $purchaseItem] = $this->createPurchase(
            $store,
            $owner,
            $product,
            [
                'quantity' => 5,
                'unit_cost' => 10000,
                'subtotal' => 50000,
            ],
        );

        $this->actingAs($owner);

        // Incoming inventory:
        // 5 units × Rp14,000 = Rp70,000.
        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('received_date', '2026-12-23')
            ->set('items', [
                [
                    'purchase_item_id' => (string) $purchaseItem->id,
                    'quantity' => '5.000',
                    'unit_cost' => '14000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $stock = InventoryStock::query()
            ->where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        // Weighted average:
        // (100,000 + 70,000) / (10 + 5)
        // = Rp11,333.333...
        // Rounded to Rp11,333.
        $this->assertSame('15.000', $stock->quantity);
        $this->assertSame(11333, $stock->average_cost);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'movement_type' => 'purchase_in',
            'quantity' => '5.000',
            'stock_before' => '10.000',
            'stock_after' => '15.000',
        ]);
    }

    public function test_goods_receipt_groups_multiple_lines_for_the_same_product(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = Product::factory()->create();

        [$purchase, $firstPurchaseItem] = $this->createPurchase(
            $store,
            $owner,
            $product,
            [
                'quantity' => 2,
                'unit_cost' => 10000,
                'subtotal' => 20000,
            ],
        );

        $secondPurchaseItem = $purchase->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit_name' => $product->unit->name,
            'unit_abbreviation' => $product->unit->abbreviation,
            'quantity' => 3,
            'unit_cost' => 10000,
            'subtotal' => 30000,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('received_date', '2026-12-23')
            ->set('items', [
                [
                    'purchase_item_id' => (string) $firstPurchaseItem->id,
                    'quantity' => '2.000',
                    'unit_cost' => '10000',
                ],
                [
                    'purchase_item_id' => (string) $secondPurchaseItem->id,
                    'quantity' => '3.000',
                    'unit_cost' => '12000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $stock = InventoryStock::query()
            ->where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->assertSame('5.000', $stock->quantity);
        $this->assertSame(11200, $stock->average_cost);

        $goodsReceipt = GoodsReceipt::query()
            ->where('purchase_id', $purchase->id)
            ->firstOrFail();

        $this->assertSame(
            1,
            StockMovement::query()
                ->where('reference_type', GoodsReceipt::class)
                ->where('reference_id', $goodsReceipt->id)
                ->count()
        );

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'movement_type' => 'purchase_in',
            'quantity' => '5.000',
            'stock_before' => '0.000',
            'stock_after' => '5.000',
        ]);
    }

    public function test_multiple_partial_goods_receipts_accumulate_inventory_and_recalculate_average_cost(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = Product::factory()->create();

        [$purchase, $purchaseItem] = $this->createPurchase(
            $store,
            $owner,
            $product,
            [
                'quantity' => 5,
                'unit_cost' => 10000,
                'subtotal' => 50000,
            ],
        );

        $this->actingAs($owner);

        // First receipt: 2 units at Rp10,000.
        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('received_date', '2026-12-23')
            ->set('items', [
                [
                    'purchase_item_id' => (string) $purchaseItem->id,
                    'quantity' => '2.000',
                    'unit_cost' => '10000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        // Second receipt: remaining 3 units at Rp14,000.
        $purchase->refresh();

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchase,
        ])
            ->set('received_date', '2026-12-23')
            ->set('items', [
                [
                    'purchase_item_id' => (string) $purchaseItem->id,
                    'quantity' => '3.000',
                    'unit_cost' => '14000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $stock = InventoryStock::query()
            ->where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->assertSame('5.000', $stock->quantity);
        $this->assertSame(12400, $stock->average_cost);

        $this->assertSame(
            2,
            StockMovement::query()
                ->where('store_id', $store->id)
                ->where('product_id', $product->id)
                ->where('movement_type', 'purchase_in')
                ->count()
        );

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'movement_type' => 'purchase_in',
            'quantity' => '3.000',
            'stock_before' => '2.000',
            'stock_after' => '5.000',
        ]);

        $this->assertSame(
            2,
            GoodsReceipt::query()
                ->where('purchase_id', $purchase->id)
                ->whereNotNull('inventory_processed_at')
                ->count()
        );
    }

    public function test_processing_the_same_goods_receipt_twice_does_not_duplicate_inventory(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = Product::factory()->create();

        [$purchase, $purchaseItem] = $this->createPurchase(
            $store,
            $owner,
            $product,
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
            ->set('received_date', '2026-12-23')
            ->set('items', [
                [
                    'purchase_item_id' => (string) $purchaseItem->id,
                    'quantity' => '5.000',
                    'unit_cost' => '12000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $goodsReceipt = GoodsReceipt::query()
            ->where('purchase_id', $purchase->id)
            ->firstOrFail();

        $stockBefore = InventoryStock::query()
            ->where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $movementCountBefore = StockMovement::query()
            ->where('reference_type', GoodsReceipt::class)
            ->where('reference_id', $goodsReceipt->id)
            ->count();

        $processedAtBefore = $goodsReceipt->inventory_processed_at;

        DB::transaction(function () use ($goodsReceipt) {
            app(GoodsReceiptInventoryService::class)->process($goodsReceipt);
        });

        $stockAfter = InventoryStock::query()
            ->where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $goodsReceipt->refresh();

        $this->assertSame('5.000', $stockAfter->quantity);
        $this->assertSame(12000, $stockAfter->average_cost);

        $this->assertSame(
            $movementCountBefore,
            StockMovement::query()
                ->where('reference_type', GoodsReceipt::class)
                ->where('reference_id', $goodsReceipt->id)
                ->count()
        );

        $this->assertEquals(
            $processedAtBefore,
            $goodsReceipt->inventory_processed_at
        );

        $this->assertSame(
            $stockBefore->quantity,
            $stockAfter->quantity
        );
    }

    public function test_goods_receipt_inventory_is_isolated_between_stores(): void
    {
        $storeA = $this->createStore();
        $storeB = $this->createStore();

        $ownerA = $this->createUserWithRole('owner', $storeA);
        $ownerB = $this->createUserWithRole('owner', $storeB);

        $product = Product::factory()->create();

        [$purchaseA, $purchaseItemA] = $this->createPurchase(
            $storeA,
            $ownerA,
            $product,
            [
                'quantity' => 5,
                'unit_cost' => 10000,
                'subtotal' => 50000,
            ],
        );

        [$purchaseB, $purchaseItemB] = $this->createPurchase(
            $storeB,
            $ownerB,
            $product,
            [
                'quantity' => 5,
                'unit_cost' => 10000,
                'subtotal' => 50000,
            ],
        );

        $this->actingAs($ownerA);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchaseA,
        ])
            ->set('received_date', '2026-12-23')
            ->set('items', [
                [
                    'purchase_item_id' => (string) $purchaseItemA->id,
                    'quantity' => '5.000',
                    'unit_cost' => '10000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->actingAs($ownerB);

        Volt::test('pages.procurement.goods-receipts.create', [
            'purchase' => $purchaseB,
        ])
            ->set('received_date', '2026-12-23')
            ->set('items', [
                [
                    'purchase_item_id' => (string) $purchaseItemB->id,
                    'quantity' => '5.000',
                    'unit_cost' => '12000',
                ],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $stockA = InventoryStock::query()
            ->where('store_id', $storeA->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $stockB = InventoryStock::query()
            ->where('store_id', $storeB->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->assertSame('5.000', $stockA->quantity);
        $this->assertSame(10000, $stockA->average_cost);

        $this->assertSame('5.000', $stockB->quantity);
        $this->assertSame(12000, $stockB->average_cost);

        $this->assertDatabaseCount('inventory_stocks', 2);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $storeA->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
            'stock_after' => '5.000',
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $storeB->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
            'stock_after' => '5.000',
        ]);
    }

    public function test_goods_receipt_inventory_changes_are_rolled_back_when_stock_movement_creation_fails(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = Product::factory()->create();

        [$purchase, $purchaseItem] = $this->createPurchase(
            $store,
            $owner,
            $product,
            [
                'quantity' => 5,
                'unit_cost' => 10000,
                'subtotal' => 50000,
            ],
        );

        Event::listen(
            'eloquent.creating: '.StockMovement::class,
            function () {
                throw new RuntimeException('Simulated stock movement failure.');
            }
        );

        $this->actingAs($owner);

        $exceptionWasThrown = false;

        try {
            Volt::test('pages.procurement.goods-receipts.create', [
                'purchase' => $purchase,
            ])
                ->set('received_date', '2026-12-23')
                ->set('items', [
                    [
                        'purchase_item_id' => (string) $purchaseItem->id,
                        'quantity' => '5.000',
                        'unit_cost' => '12000',
                    ],
                ])
                ->call('save');
        } catch (RuntimeException $exception) {
            $exceptionWasThrown = true;

            $this->assertSame(
                'Simulated stock movement failure.',
                $exception->getMessage()
            );
        }

        $this->assertTrue(
            $exceptionWasThrown,
            'Expected stock movement creation to throw an exception.'
        );

        $this->assertDatabaseMissing('goods_receipts', [
            'purchase_id' => $purchase->id,
        ]);

        $this->assertDatabaseMissing('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);

        $this->assertDatabaseMissing('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);

        $this->assertSame(
            'ordered',
            $purchase->fresh()->status
        );
    }

    public function test_goods_receipt_rejects_inventory_quantity_exceeding_decimal_capacity(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = Product::factory()->create();

        InventoryStock::query()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => '99999999999.000',
            'average_cost' => 10000,
        ]);

        [$purchase, $purchaseItem] = $this->createPurchase(
            $store,
            $owner,
            $product,
            [
                'quantity' => 1,
                'unit_cost' => 10000,
                'subtotal' => 10000,
            ],
        );

        $this->actingAs($owner);

        $exceptionWasThrown = false;

        try {
            Volt::test('pages.procurement.goods-receipts.create', [
                'purchase' => $purchase,
            ])
                ->set('received_date', '2026-12-23')
                ->set('items', [
                    [
                        'purchase_item_id' => (string) $purchaseItem->id,
                        'quantity' => '1.000',
                        'unit_cost' => '12000',
                    ],
                ])
                ->call('save');
        } catch (RuntimeException $exception) {
            $exceptionWasThrown = true;

            $this->assertSame(
                'The resulting inventory quantity exceeds the maximum supported value.',
                $exception->getMessage()
            );
        }

        $this->assertTrue(
            $exceptionWasThrown,
            'Expected inventory quantity overflow to be rejected.'
        );

        $stock = InventoryStock::query()
            ->where('store_id', $store->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->assertSame('99999999999.000', $stock->quantity);
        $this->assertSame(10000, $stock->average_cost);

        $this->assertDatabaseMissing('goods_receipts', [
            'purchase_id' => $purchase->id,
        ]);

        $this->assertDatabaseMissing('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);

        $this->assertSame('ordered', $purchase->fresh()->status);
    }

    public function test_service_rejects_purchase_item_from_another_purchase(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole('owner', $store);

        $product = Product::factory()->create();

        [$purchaseA] = $this->createPurchase(
            $store,
            $owner,
            $product,
        );

        [$purchaseB, $purchaseItemB] = $this->createPurchase(
            $store,
            $owner,
            $product,
        );

        $goodsReceipt = GoodsReceipt::factory()->create([
            'purchase_id' => $purchaseA->id,
            'user_id' => $owner->id,
        ]);

        $goodsReceipt->items()->create([
            'purchase_item_id' => $purchaseItemB->id,
            'quantity' => '1.000',
            'unit_cost' => 12000,
            'subtotal' => 12000,
        ]);

        try {
            DB::transaction(function () use ($goodsReceipt) {
                app(GoodsReceiptInventoryService::class)->process($goodsReceipt);
            });

            $this->fail('Expected invalid Purchase Item relationship to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'A goods receipt item has no valid purchase item or product.',
                $exception->getMessage()
            );
        }

        $this->assertNull(
            $goodsReceipt->fresh()->inventory_processed_at
        );

        $this->assertDatabaseMissing('inventory_stocks', [
            'store_id' => $store->id,
            'product_id' => $product->id,
        ]);

        $this->assertDatabaseMissing('stock_movements', [
            'reference_type' => GoodsReceipt::class,
            'reference_id' => $goodsReceipt->id,
        ]);
    }
}
