<?php

namespace Tests\Feature\Sales;

use App\Models\InventoryStock;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SalesReturnItem;
use App\Models\Store;
use App\Models\User;
use App\Services\Sales\SaleCartService;
use App\Services\Sales\SaleCheckoutService;
use App\Services\Sales\SalesReturnService;
use App\Services\Shifts\CashierShiftService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesReturnTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $admin;

    private Product $product;

    private Sale $sale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::query()->create([
            'name' => 'Toko Testing',
            'code' => 'TOKO-TEST',
            'is_active' => true,
        ]);

        $this->admin = $this->createUser(
            $this->store,
            'admin'
        );

        $cashier = $this->createUser(
            $this->store,
            'cashier'
        );

        $this->product = Product::factory()->create([
            'selling_price' => 10000,
            'is_active' => true,
        ]);

        InventoryStock::query()->create([
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'quantity' => '10.000',
            'average_cost' => 6000,
        ]);

        $cash = PaymentMethod::query()->create([
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);

        app(CashierShiftService::class)->open(
            $cashier,
            100000,
        );

        $item = app(SaleCartService::class)->addItem(
            $cashier,
            $this->product->id,
            '4'
        );

        $draft = Sale::query()->findOrFail($item->sale_id);

        $this->sale = app(SaleCheckoutService::class)->checkout(
            user: $cashier,
            saleId: $draft->id,
            paymentMethodId: $cash->id,
            receivedAmount: 40000,
        );
    }

    private function createUser(
        Store $store,
        string $roleSlug
    ): User {
        $role = Role::query()->firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => ucfirst($roleSlug)]
        );

        return User::factory()->create([
            'role_id' => $role->id,
            'store_id' => $store->id,
            'email_verified_at' => now(),
        ]);
    }

    private function returnItem(
        string $quantity,
        string $disposition = SalesReturnItem::DISPOSITION_RESTOCK
    ): array {
        return [
            [
                'sale_item_id' => $this->sale->items()->firstOrFail()->id,
                'quantity' => $quantity,
                'stock_disposition' => $disposition,
            ],
        ];
    }

    public function test_admin_can_process_partial_return(): void
    {
        $result = app(SalesReturnService::class)->process(
            $this->sale,
            $this->admin,
            'Produk dikembalikan pelanggan.',
            $this->returnItem('1.000')
        );

        $this->assertSame(10000, $result->total_amount);

        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id,
            'status' => Sale::STATUS_PARTIALLY_RETURNED,
        ]);

        $this->assertDatabaseHas('sales_return_items', [
            'sales_return_id' => $result->id,
            'quantity' => '1.000',
            'subtotal' => 10000,
            'stock_disposition' => SalesReturnItem::DISPOSITION_RESTOCK,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'quantity' => '7.000',
            'average_cost' => 6000,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'movement_type' => 'sales_return_in',
            'reference_id' => $result->id,
        ]);

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_multiple_returns_can_fully_return_a_sale(): void
    {
        $service = app(SalesReturnService::class);

        $first = $service->process(
            $this->sale,
            $this->admin,
            'Retur pertama.',
            $this->returnItem('1.500')
        );

        $second = $service->process(
            $this->sale,
            $this->admin,
            'Retur kedua.',
            $this->returnItem('2.500')
        );

        $this->assertSame(15000, $first->total_amount);
        $this->assertSame(25000, $second->total_amount);

        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id,
            'status' => Sale::STATUS_RETURNED,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'quantity' => '10.000',
        ]);

        $this->assertDatabaseCount('sales_returns', 2);
        $this->assertDatabaseCount('sales_return_items', 2);
    }

    public function test_return_cannot_exceed_remaining_quantity(): void
    {
        $service = app(SalesReturnService::class);

        $service->process(
            $this->sale,
            $this->admin,
            'Retur pertama.',
            $this->returnItem('3.000')
        );

        try {
            $service->process(
                $this->sale,
                $this->admin,
                'Retur berlebihan.',
                $this->returnItem('2.000')
            );

            $this->fail('Excessive return quantity was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'items.0.quantity',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount('sales_returns', 1);
        $this->assertDatabaseCount('sales_return_items', 1);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'quantity' => '9.000',
        ]);
    }

    public function test_damaged_items_do_not_increase_stock(): void
    {
        $result = app(SalesReturnService::class)->process(
            $this->sale,
            $this->admin,
            'Produk rusak.',
            $this->returnItem(
                '2.000',
                SalesReturnItem::DISPOSITION_DAMAGED
            )
        );

        $this->assertSame(20000, $result->total_amount);

        $this->assertDatabaseHas('sales_return_items', [
            'sales_return_id' => $result->id,
            'stock_disposition' => SalesReturnItem::DISPOSITION_DAMAGED,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'quantity' => '6.000',
        ]);

        $this->assertDatabaseMissing('stock_movements', [
            'reference_type' => $result::class,
            'reference_id' => $result->id,
            'movement_type' => 'sales_return_in',
        ]);
    }

    public function test_restock_uses_historical_unit_cost(): void
    {
        InventoryStock::query()
            ->where('store_id', $this->store->id)
            ->where('product_id', $this->product->id)
            ->update(['average_cost' => 8000]);

        app(SalesReturnService::class)->process(
            $this->sale,
            $this->admin,
            'Retur barang layak jual.',
            $this->returnItem('2.000')
        );

        // (6 × 8.000 + 2 × 6.000) / 8 = 7.500
        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'quantity' => '8.000',
            'average_cost' => 7500,
        ]);
    }

    public function test_cashier_cannot_process_sales_return(): void
    {
        $cashier = $this->createUser($this->store, 'cashier');

        try {
            app(SalesReturnService::class)->process(
                $this->sale,
                $cashier,
                'Retur pelanggan.',
                $this->returnItem('1.000')
            );

            $this->fail('Cashier was allowed to process a return.');
        } catch (AuthorizationException $exception) {
            $this->assertDatabaseCount('sales_returns', 0);
        }

        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id,
            'status' => Sale::STATUS_COMPLETED,
        ]);
    }

    public function test_admin_cannot_return_another_store_sale(): void
    {
        $otherStore = Store::query()->create([
            'name' => 'Toko Lain',
            'code' => 'TOKO-LAIN',
            'is_active' => true,
        ]);

        $otherAdmin = $this->createUser($otherStore, 'admin');

        try {
            app(SalesReturnService::class)->process(
                $this->sale,
                $otherAdmin,
                'Retur lintas outlet.',
                $this->returnItem('1.000')
            );

            $this->fail('Cross-store return was allowed.');
        } catch (ModelNotFoundException $exception) {
            $this->assertDatabaseCount('sales_returns', 0);
        }

        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id,
            'status' => Sale::STATUS_COMPLETED,
        ]);
    }

    public function test_zero_quantity_is_rejected(): void
    {
        try {
            app(SalesReturnService::class)->process(
                $this->sale,
                $this->admin,
                'Retur tidak valid.',
                $this->returnItem('0.000')
            );

            $this->fail('Zero return quantity was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'items.0.quantity',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount('sales_returns', 0);
        $this->assertDatabaseCount('sales_return_items', 0);
    }

    public function test_owner_can_process_sales_return(): void
    {
        $owner = $this->createUser($this->store, 'owner');

        $result = app(SalesReturnService::class)->process(
            $this->sale,
            $owner,
            'Retur oleh owner.',
            $this->returnItem('4.000')
        );

        $this->assertSame(40000, $result->total_amount);

        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id,
            'status' => Sale::STATUS_RETURNED,
        ]);
    }

        public function test_partial_returns_allocate_discount_and_tax(): void
    {
        // Original subtotal: 40,000
        // Discount: 5,000
        // Tax: 3,000
        // Final total: 38,000
        $this->sale->update([
            'discount_amount' => 5000,
            'tax_amount' => 3000,
            'total_amount' => 38000,
        ]);

        $service = app(SalesReturnService::class);

        $first = $service->process(
            $this->sale,
            $this->admin,
            'Retur pertama.',
            $this->returnItem('1.000')
        );

        $second = $service->process(
            $this->sale,
            $this->admin,
            'Retur sisanya.',
            $this->returnItem('3.000')
        );

        $this->assertSame(9500, $first->total_amount);
        $this->assertSame(28500, $second->total_amount);

        $this->assertSame(
            $this->sale->fresh()->total_amount,
            $first->total_amount + $second->total_amount
        );

        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id,
            'status' => Sale::STATUS_RETURNED,
        ]);
    }

    public function test_multiple_returns_preserve_rounding(): void
    {
        // Force a total that cannot be divided evenly by four.
        $this->sale->update([
            'discount_amount' => 1,
            'tax_amount' => 0,
            'total_amount' => 39999,
        ]);

        $service = app(SalesReturnService::class);

        $first = $service->process(
            $this->sale,
            $this->admin,
            'Retur pertama.',
            $this->returnItem('1.000')
        );

        $second = $service->process(
            $this->sale,
            $this->admin,
            'Retur kedua.',
            $this->returnItem('1.000')
        );

        $third = $service->process(
            $this->sale,
            $this->admin,
            'Retur terakhir.',
            $this->returnItem('2.000')
        );

        $this->assertSame(10000, $first->total_amount);
        $this->assertSame(10000, $second->total_amount);
        $this->assertSame(19999, $third->total_amount);

        $this->assertSame(
            39999,
            $first->total_amount
                + $second->total_amount
                + $third->total_amount
        );

        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id,
            'status' => Sale::STATUS_RETURNED,
        ]);
    }

    public function test_draft_sale_cannot_be_returned(): void
    {
        $this->sale->update([
            'status' => Sale::STATUS_DRAFT,
        ]);

        try {
            app(SalesReturnService::class)->process(
                $this->sale,
                $this->admin,
                'Retur draft.',
                $this->returnItem('1.000')
            );

            $this->fail('Draft sale was allowed to be returned.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale', $exception->errors());
        }

        $this->assertDatabaseCount('sales_returns', 0);
    }

    public function test_fully_returned_sale_cannot_be_returned_again(): void
    {
        $service = app(SalesReturnService::class);

        $service->process(
            $this->sale,
            $this->admin,
            'Retur penuh.',
            $this->returnItem('4.000')
        );

        try {
            $service->process(
                $this->sale,
                $this->admin,
                'Retur tambahan.',
                $this->returnItem('1.000')
            );

            $this->fail('Fully returned sale was returned again.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale', $exception->errors());
        }

        $this->assertDatabaseCount('sales_returns', 1);
        $this->assertDatabaseCount('sales_return_items', 1);
    }

    public function test_duplicate_sale_items_are_rejected(): void
    {
        $item = $this->returnItem('1.000')[0];

        try {
            app(SalesReturnService::class)->process(
                $this->sale,
                $this->admin,
                'Item duplikat.',
                [$item, $item]
            );

            $this->fail('Duplicate sale items were accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'items.0.sale_item_id',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount('sales_returns', 0);
        $this->assertDatabaseCount('sales_return_items', 0);
    }

    public function test_inactive_store_cannot_process_return(): void
    {
        $this->store->update([
            'is_active' => false,
        ]);

        try {
            app(SalesReturnService::class)->process(
                $this->sale,
                $this->admin,
                'Retur outlet nonaktif.',
                $this->returnItem('1.000')
            );

            $this->fail('Inactive store was allowed to process a return.');
        } catch (
            AuthorizationException |
            \Symfony\Component\HttpKernel\Exception\HttpException $exception
        ) {
            if ($exception instanceof
                \Symfony\Component\HttpKernel\Exception\HttpException
            ) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }

        $this->assertDatabaseCount('sales_returns', 0);

        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id,
            'status' => Sale::STATUS_COMPLETED,
        ]);
    }

    public function test_invalid_sale_item_rejects_entire_return(): void
    {
        $validItem = $this->returnItem('1.000')[0];

        $invalidItem = [
            'sale_item_id' => 999999,
            'quantity' => '1.000',
            'stock_disposition' => SalesReturnItem::DISPOSITION_RESTOCK,
        ];

        try {
            app(SalesReturnService::class)->process(
                $this->sale,
                $this->admin,
                'Salah satu item tidak valid.',
                [$validItem, $invalidItem]
            );

            $this->fail('Invalid sale item was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'items.1.sale_item_id',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount('sales_returns', 0);
        $this->assertDatabaseCount('sales_return_items', 0);

        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id,
            'status' => Sale::STATUS_COMPLETED,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'quantity' => '6.000',
        ]);
    }

    public function test_restock_failure_rolls_back_return(): void
    {
        InventoryStock::query()
            ->where('store_id', $this->store->id)
            ->where('product_id', $this->product->id)
            ->update([
                'quantity' => '99999999999.999',
            ]);

        try {
            app(SalesReturnService::class)->process(
                $this->sale,
                $this->admin,
                'Pengujian batas stok.',
                $this->returnItem('1.000')
            );

            $this->fail('Inventory overflow was accepted.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'The resulting inventory quantity exceeds the maximum supported value.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('sales_returns', 0);
        $this->assertDatabaseCount('sales_return_items', 0);

        $this->assertDatabaseHas('sales', [
            'id' => $this->sale->id,
            'status' => Sale::STATUS_COMPLETED,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'quantity' => '99999999999.999',
        ]);

        $this->assertDatabaseMissing('stock_movements', [
            'movement_type' => 'sales_return_in',
        ]);
    }
}
