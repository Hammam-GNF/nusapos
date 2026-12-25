<?php

namespace Tests\Feature\Procurement;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcurementRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplier_has_many_purchases(): void
    {
        $supplier = Supplier::factory()->create();

        Purchase::factory()->count(2)->create([
            'supplier_id' => $supplier->id,
        ]);

        $this->assertCount(2, $supplier->purchases);

        $this->assertTrue(
            $supplier->purchases->every(
                fn (Purchase $purchase) => $purchase->supplier_id === $supplier->id
            )
        );
    }

    public function test_purchase_has_correct_relationships(): void
    {
        $purchase = Purchase::factory()->create();

        $this->assertInstanceOf(Store::class, $purchase->store);
        $this->assertInstanceOf(Supplier::class, $purchase->supplier);
        $this->assertInstanceOf(User::class, $purchase->user);

        $this->assertEquals($purchase->id, $purchase->store->purchases->first()->id);
        $this->assertEquals($purchase->id, $purchase->supplier->purchases->first()->id);
        $this->assertEquals($purchase->id, $purchase->user->purchases->first()->id);
    }

    public function test_purchase_has_many_items_and_goods_receipts(): void
    {
        $purchase = Purchase::factory()->create();

        PurchaseItem::factory()->count(2)->create([
            'purchase_id' => $purchase->id,
        ]);

        GoodsReceipt::factory()->count(2)->create([
            'purchase_id' => $purchase->id,
        ]);

        $this->assertCount(2, $purchase->items);
        $this->assertCount(2, $purchase->goodsReceipts);
    }

    public function test_purchase_item_belongs_to_purchase_and_product(): void
    {
        $purchase = Purchase::factory()->create();
        $product = Product::factory()->create();

        $purchaseItem = PurchaseItem::factory()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
        ]);

        $this->assertEquals($purchase->id, $purchaseItem->purchase->id);
        $this->assertEquals($product->id, $purchaseItem->product->id);

        $this->assertTrue(
            $product->purchaseItems->contains('id', $purchaseItem->id)
        );
    }

    public function test_goods_receipt_belongs_to_purchase_and_user(): void
    {
        $purchase = Purchase::factory()->create();
        $user = User::factory()->create();

        $goodsReceipt = GoodsReceipt::factory()->create([
            'purchase_id' => $purchase->id,
            'user_id' => $user->id,
        ]);

        $this->assertEquals($purchase->id, $goodsReceipt->purchase->id);
        $this->assertEquals($user->id, $goodsReceipt->user->id);

        $this->assertTrue(
            $purchase->goodsReceipts->contains('id', $goodsReceipt->id)
        );

        $this->assertTrue(
            $user->goodsReceipts->contains('id', $goodsReceipt->id)
        );
    }

    public function test_goods_receipt_has_many_items(): void
    {
        $purchase = Purchase::factory()->create();

        $purchaseItem = PurchaseItem::factory()->create([
            'purchase_id' => $purchase->id,
        ]);

        $goodsReceipt = GoodsReceipt::factory()->create([
            'purchase_id' => $purchase->id,
        ]);

        GoodsReceiptItem::factory()->count(2)->create([
            'goods_receipt_id' => $goodsReceipt->id,
            'purchase_item_id' => $purchaseItem->id,
        ]);

        $this->assertCount(2, $goodsReceipt->items);
    }

    public function test_goods_receipt_item_belongs_to_correct_records(): void
    {
        $purchase = Purchase::factory()->create();

        $purchaseItem = PurchaseItem::factory()->create([
            'purchase_id' => $purchase->id,
        ]);

        $goodsReceipt = GoodsReceipt::factory()->create([
            'purchase_id' => $purchase->id,
        ]);

        $goodsReceiptItem = GoodsReceiptItem::factory()->create([
            'goods_receipt_id' => $goodsReceipt->id,
            'purchase_item_id' => $purchaseItem->id,
        ]);

        $this->assertEquals(
            $goodsReceipt->id,
            $goodsReceiptItem->goodsReceipt->id
        );

        $this->assertEquals(
            $purchaseItem->id,
            $goodsReceiptItem->purchaseItem->id
        );

        $this->assertTrue(
            $goodsReceipt->items->contains('id', $goodsReceiptItem->id)
        );

        $this->assertTrue(
            $purchaseItem->goodsReceiptItems->contains('id', $goodsReceiptItem->id)
        );
    }

    public function test_purchase_item_preserves_decimal_quantity_precision(): void
    {
        $purchaseItem = PurchaseItem::factory()->create([
            'quantity' => 12.345,
        ]);

        $this->assertSame('12.345', $purchaseItem->quantity);
    }

    public function test_goods_receipt_item_preserves_decimal_quantity_precision(): void
    {
        $goodsReceiptItem = GoodsReceiptItem::factory()->create([
            'quantity' => 3.125,
        ]);

        $this->assertSame('3.125', $goodsReceiptItem->quantity);
    }
}
