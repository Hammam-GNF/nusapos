<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\GoodsReceipt;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_has_many_sales(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();

        Sale::create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'invoice_number' => 'INV-USER-001',
        ]);

        $this->assertCount(1, $user->sales);

        $this->assertTrue(
            $user->sales->every(
                fn (Sale $sale) => $sale->user_id === $user->id
            )
        );
    }

    public function test_store_has_many_sales(): void
    {
        $store = Store::factory()->create();
        $user = User::factory()->create();

        Sale::create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'invoice_number' => 'INV-STORE-001',
        ]);

        $this->assertCount(1, $store->sales);

        $this->assertTrue(
            $store->sales->every(
                fn (Sale $sale) => $sale->store_id === $store->id
            )
        );
    }

    public function test_sale_belongs_to_store_and_user(): void
    {
        $store = Store::factory()->create();
        $user = User::factory()->create();

        $sale = Sale::create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'invoice_number' => 'INV-REL-001',
        ]);

        $this->assertEquals($store->id, $sale->store->id);
        $this->assertEquals($user->id, $sale->user->id);

        $this->assertTrue(
            $store->sales->contains('id', $sale->id)
        );

        $this->assertTrue(
            $user->sales->contains('id', $sale->id)
        );
    }

    public function test_product_has_many_sale_items(): void
    {
        $product = Product::factory()->create();

        $sale = Sale::create([
            'store_id' => Store::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
            'invoice_number' => 'INV-PRODUCT-001',
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 2,
            'unit_price' => 20000,
            'unit_cost' => 15000,
            'discount_amount' => 0,
            'subtotal' => 40000,
        ]);

        $this->assertCount(1, $product->saleItems);

        $this->assertTrue(
            $product->saleItems->every(
                fn (SaleItem $item) => $item->product_id === $product->id
            )
        );
    }

    public function test_sale_has_many_sale_items_and_payments(): void
    {
        $sale = Sale::create([
            'store_id' => Store::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
            'invoice_number' => 'INV-CHILDREN-001',
        ]);

        $product = Product::factory()->create();

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 1,
            'unit_price' => 25000,
            'unit_cost' => 18000,
            'discount_amount' => 0,
            'subtotal' => 25000,
        ]);

        $paymentMethod = PaymentMethod::create([
            'name' => 'Cash',
            'code' => 'cash-test',
            'is_active' => true,
        ]);

        Payment::create([
            'sale_id' => $sale->id,
            'payment_method_id' => $paymentMethod->id,
            'amount' => 25000,
            'received_amount' => 30000,
            'change_amount' => 5000,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->assertCount(1, $sale->items);
        $this->assertCount(1, $sale->payments);

        $this->assertTrue(
            $sale->items->every(
                fn (SaleItem $item) => $item->sale_id === $sale->id
            )
        );

        $this->assertTrue(
            $sale->payments->every(
                fn (Payment $payment) => $payment->sale_id === $sale->id
            )
        );
    }

    public function test_sale_item_belongs_to_sale_and_product(): void
    {
        $sale = Sale::create([
            'store_id' => Store::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
            'invoice_number' => 'INV-ITEM-001',
        ]);

        $product = Product::factory()->create();

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 3,
            'unit_price' => 15000,
            'unit_cost' => 10000,
            'discount_amount' => 0,
            'subtotal' => 45000,
        ]);

        $this->assertEquals($sale->id, $saleItem->sale->id);
        $this->assertEquals($product->id, $saleItem->product->id);

        $this->assertTrue(
            $sale->items->contains('id', $saleItem->id)
        );

        $this->assertTrue(
            $product->saleItems->contains('id', $saleItem->id)
        );
    }

    public function test_payment_belongs_to_sale_and_payment_method(): void
    {
        $sale = Sale::create([
            'store_id' => Store::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
            'invoice_number' => 'INV-PAYMENT-001',
        ]);

        $paymentMethod = PaymentMethod::create([
            'name' => 'Cash',
            'code' => 'cash-payment-test',
            'is_active' => true,
        ]);

        $payment = Payment::create([
            'sale_id' => $sale->id,
            'payment_method_id' => $paymentMethod->id,
            'amount' => 50000,
            'received_amount' => 50000,
            'change_amount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->assertEquals($sale->id, $payment->sale->id);
        $this->assertEquals(
            $paymentMethod->id,
            $payment->paymentMethod->id
        );

        $this->assertTrue(
            $sale->payments->contains('id', $payment->id)
        );

        $this->assertTrue(
            $paymentMethod->payments->contains('id', $payment->id)
        );
    }

    public function test_customer_has_many_sales_and_sale_belongs_to_customer(): void
    {
        $customer = Customer::factory()->create();

        $sale = Sale::create([
            'store_id' => Store::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-CUSTOMER-001',
        ]);

        $this->assertEquals($customer->id, $sale->customer->id);

        $this->assertCount(1, $customer->sales);

        $this->assertTrue(
            $customer->sales->contains('id', $sale->id)
        );
    }

    public function test_sale_can_exist_without_customer(): void
    {
        $sale = Sale::create([
            'store_id' => Store::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
            'invoice_number' => 'INV-NO-CUSTOMER-001',
        ]);

        $this->assertNull($sale->customer_id);
        $this->assertNull($sale->customer);
        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => null,
        ]);
    }

    public function test_deleting_customer_preserves_sales_and_sets_customer_id_to_null(): void
    {
        $customer = Customer::factory()->create();

        $sale = Sale::create([
            'store_id' => Store::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-CUSTOMER-DELETE-001',
        ]);

        $customer->delete();

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'invoice_number' => 'INV-CUSTOMER-DELETE-001',
            'customer_id' => null,
        ]);

        $this->assertDatabaseMissing('customers', [
            'id' => $customer->id,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
        ]);
    }

    public function test_stock_movement_can_reference_sale(): void
    {
        $sale = Sale::create([
            'store_id' => Store::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
            'invoice_number' => 'INV-MORPH-001',
        ]);

        $stockMovement = StockMovement::create([
            'store_id' => $sale->store_id,
            'product_id' => Product::factory()->create()->id,
            'user_id' => $sale->user_id,
            'movement_type' => 'sale_out',
            'quantity' => 2,
            'stock_before' => 10,
            'stock_after' => 8,
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
        ]);

        $this->assertInstanceOf(Sale::class, $stockMovement->reference);
        $this->assertEquals($sale->id, $stockMovement->reference->id);
    }

    public function test_stock_movement_can_reference_goods_receipt(): void
    {
        $goodsReceipt = GoodsReceipt::factory()->create();

        $stockMovement = StockMovement::create([
            'store_id' => $goodsReceipt->purchase->store_id,
            'product_id' => Product::factory()->create()->id,
            'user_id' => $goodsReceipt->user_id,
            'movement_type' => 'purchase_in',
            'quantity' => 5,
            'stock_before' => 0,
            'stock_after' => 5,
            'reference_type' => GoodsReceipt::class,
            'reference_id' => $goodsReceipt->id,
        ]);

        $this->assertInstanceOf(
            GoodsReceipt::class,
            $stockMovement->reference
        );

        $this->assertEquals(
            $goodsReceipt->id,
            $stockMovement->reference->id
        );
    }
}
