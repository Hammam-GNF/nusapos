<?php

namespace Tests\Feature\Sales;

use App\Models\CashierShift;
use App\Models\InventoryStock;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\Sales\SaleCartService;
use App\Services\Sales\SaleCheckoutService;
use App\Services\Shifts\CashierShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class SaleCheckoutServiceTest extends TestCase
{
    use RefreshDatabase;

    private PaymentMethod $cashPaymentMethod;

    private PaymentMethod $transferPaymentMethod;

    private PaymentMethod $qrisPaymentMethod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cashPaymentMethod = PaymentMethod::query()->create([
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);

        $this->transferPaymentMethod = PaymentMethod::query()->create([
            'name' => 'Transfer',
            'code' => 'transfer',
            'is_active' => true,
        ]);

        $this->qrisPaymentMethod = PaymentMethod::query()->create([
            'name' => 'QRIS',
            'code' => 'qris',
            'is_active' => true,
        ]);
    }

    private function createStore(array $attributes = []): Store
    {
        return Store::query()->create(array_merge([
            'name' => 'Test Store',
            'code' => 'TEST-STORE',
            'is_active' => true,
        ], $attributes));
    }

    private function createUser(Store $store): User
    {
        $role = Role::query()->firstOrCreate(
            ['slug' => 'cashier'],
            ['name' => 'Cashier'],
        );

        $user = User::factory()->create([
            'store_id' => $store->id,
            'role_id' => $role->id,
            'email_verified_at' => now(),
        ]);

        app(CashierShiftService::class)->open(
            $user,
            100000,
        );

        return $user;
    }

    private function createProduct(array $attributes = []): Product
    {
        return Product::factory()->create($attributes);
    }

    private function createStock(
        Store $store,
        Product $product,
        string $quantity = '10.000',
        int $averageCost = 5000
    ): InventoryStock {
        return InventoryStock::query()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'average_cost' => $averageCost,
        ]);
    }

    private function createCart(
        User $user,
        Product $product,
        string $quantity = '2'
    ): Sale {
        $item = app(SaleCartService::class)->addItem(
            $user,
            $product->id,
            $quantity
        );

        return Sale::query()->findOrFail($item->sale_id);
    }

    private function checkoutWithCash(
        User $user,
        int $saleId,
        ?int $receivedAmount = null,
    ): Sale {
        return app(SaleCheckoutService::class)->checkout(
            $user,
            $saleId,
            $this->cashPaymentMethod->id,
            $receivedAmount,
        );
    }

    public function test_it_completes_sale_and_processes_cash_payment(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock(
            $store,
            $product,
            '10.000',
            6000
        );

        $sale = $this->createCart($user, $product, '2');

        // Weighted average cost changes while the cart is still a draft.
        $stock->update([
            'average_cost' => 7000,
        ]);

        $completedSale = $this->checkoutWithCash(
            $user,
            $sale->id,
            25000
        );

        $this->assertSame(Sale::STATUS_COMPLETED, $completedSale->status);
        $this->assertSame(20000, $completedSale->subtotal);
        $this->assertSame(0, $completedSale->discount_amount);
        $this->assertSame(20000, $completedSale->total_amount);
        $this->assertNotNull($completedSale->completed_at);

        $shift = CashierShift::query()
            ->where('user_id', $user->id)
            ->where('store_id', $store->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->firstOrFail();

        $this->assertSame(
            $shift->id,
            $completedSale->cashier_shift_id,
        );

        $this->assertTrue(
            $completedSale->relationLoaded('cashierShift'),
        );

        $this->assertTrue(
            $completedSale->cashierShift->is($shift),
        );

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'cashier_shift_id' => $shift->id,
            'status' => Sale::STATUS_COMPLETED,
        ]);

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'payment_method_id' => PaymentMethod::query()
                ->where('code', 'cash')
                ->value('id'),
            'amount' => 20000,
            'received_amount' => 25000,
            'change_amount' => 5000,
            'status' => Payment::STATUS_PAID,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '8.000',
            'average_cost' => 7000,
        ]);

        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'unit_cost' => 7000,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $user->id,
            'movement_type' => 'sale_out',
            'quantity' => '2.000',
            'stock_before' => '10.000',
            'stock_after' => '8.000',
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
        ]);

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_it_preserves_fractional_quantity_rounding_during_checkout(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 15001,
        ]);

        $stock = $this->createStock(
            $store,
            $product,
            '0.500',
            8000
        );

        $sale = $this->createCart($user, $product, '0.500');

        // Verify the cart subtotal before checkout.
        $sale->refresh();

        $this->assertSame(7501, $sale->subtotal);
        $this->assertSame(7501, $sale->total_amount);

        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => '0.500',
            'unit_price' => 15001,
            'subtotal' => 7501,
        ]);

        $completedSale = $this->checkoutWithCash(
            $user,
            $sale->id,
            7501
        );

        // Verify subtotal remains identical after checkout.
        $this->assertSame(Sale::STATUS_COMPLETED, $completedSale->status);
        $this->assertSame(7501, $completedSale->subtotal);
        $this->assertSame(7501, $completedSale->total_amount);

        // Verify payment uses the correctly rounded amount.
        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'amount' => 7501,
            'received_amount' => 7501,
            'change_amount' => 0,
            'status' => Payment::STATUS_PAID,
        ]);

        // Verify stock is fully deducted.
        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '0.000',
        ]);

        // Verify stock movement records the fractional quantity.
        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'user_id' => $user->id,
            'movement_type' => 'sale_out',
            'quantity' => '0.500',
            'stock_before' => '0.500',
            'stock_after' => '0.000',
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
        ]);

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_it_applies_transaction_discount_during_checkout(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product);

        $sale = $this->createCart($user, $product, '2');

        app(SaleCartService::class)->updateDiscount(
            $user,
            $sale->id,
            5000
        );

        $completedSale = $this->checkoutWithCash(
            $user,
            $sale->id,
            15000
        );

        $this->assertSame(20000, $completedSale->subtotal);
        $this->assertSame(5000, $completedSale->discount_amount);
        $this->assertSame(15000, $completedSale->total_amount);

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'amount' => 15000,
            'received_amount' => 15000,
            'change_amount' => 0,
        ]);
    }

    public function test_it_rejects_cash_received_below_transaction_total(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);

        $sale = $this->createCart($user, $product, '2');

        try {
            $this->checkoutWithCash(
                $user,
                $sale->id,
                19999
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('received_amount', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.000',
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_checkout_of_empty_draft(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $sale = Sale::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'invoice_number' => 'INV-EMPTY-001',
            'transaction_date' => now(),
            'status' => Sale::STATUS_DRAFT,
            'subtotal' => 0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 0,
        ]);

        try {
            $this->checkoutWithCash(
                $user,
                $sale->id,
                10000
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_checkout_when_stock_becomes_insufficient(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock(
            $store,
            $product,
            '5.000'
        );

        $sale = $this->createCart($user, $product, '2');

        // Stock decreases after the item was added to the cart.
        $stock->update([
            'quantity' => '1.000',
        ]);

        try {
            $this->checkoutWithCash(
                $user,
                $sale->id,
                20000
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '1.000',
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_checkout_when_product_becomes_inactive(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product);

        $sale = $this->createCart($user, $product, '2');

        $product->update([
            'is_active' => false,
        ]);

        try {
            $this->checkoutWithCash(
                $user,
                $sale->id,
                20000
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('product', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_checkout_when_cash_payment_method_is_inactive(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);

        $sale = $this->createCart($user, $product, '2');

        PaymentMethod::query()
            ->where('code', 'cash')
            ->update([
                'is_active' => false,
            ]);

        try {
            $this->checkoutWithCash(
                $user,
                $sale->id,
                20000
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'payment_method',
                $exception->errors()
            );
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.000',
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_checkout_of_another_users_sale(): void
    {
        $store = $this->createStore();

        $firstUser = $this->createUser($store);
        $secondUser = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product);

        $sale = $this->createCart($firstUser, $product, '2');

        try {
            $this->checkoutWithCash(
                $secondUser,
                $sale->id,
                20000
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_checkout_without_active_store(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product);

        $sale = $this->createCart($user, $product, '2');

        $store->update([
            'is_active' => false,
        ]);

        try {
            $this->checkoutWithCash(
                $user,
                $sale->id,
                20000
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('store', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_checkout_of_already_completed_sale(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);

        $sale = $this->createCart($user, $product, '2');

        $this->checkoutWithCash(
            $user,
            $sale->id,
            20000
        );

        try {
            app(SaleCheckoutService::class)->checkout(
                $user,
                $sale->id,
                20000
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale', $exception->errors());
        }

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '8.000',
        ]);

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_it_completes_sale_with_transfer_payment(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);
        $sale = $this->createCart($user, $product, '2');

        $completedSale = app(SaleCheckoutService::class)->checkout(
            $user,
            $sale->id,
            $this->transferPaymentMethod->id,
            null,
            '  TRF-20261223-001  ',
        );

        $this->assertSame(Sale::STATUS_COMPLETED, $completedSale->status);

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'payment_method_id' => $this->transferPaymentMethod->id,
            'amount' => 20000,
            'received_amount' => null,
            'change_amount' => 0,
            'reference_number' => 'TRF-20261223-001',
            'status' => Payment::STATUS_PAID,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '8.000',
        ]);

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_it_completes_sale_with_qris_payment(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);
        $sale = $this->createCart($user, $product, '2');

        $completedSale = app(SaleCheckoutService::class)->checkout(
            $user,
            $sale->id,
            $this->qrisPaymentMethod->id,
            null,
            'QRIS-20261223-001',
        );

        $this->assertSame(Sale::STATUS_COMPLETED, $completedSale->status);

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'payment_method_id' => $this->qrisPaymentMethod->id,
            'amount' => 20000,
            'received_amount' => null,
            'change_amount' => 0,
            'reference_number' => 'QRIS-20261223-001',
            'status' => Payment::STATUS_PAID,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '8.000',
        ]);

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_it_rejects_non_cash_payment_without_reference_number(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);
        $sale = $this->createCart($user, $product, '2');

        foreach ([null, '', '   '] as $referenceNumber) {
            try {
                app(SaleCheckoutService::class)->checkout(
                    $user,
                    $sale->id,
                    $this->transferPaymentMethod->id,
                    null,
                    $referenceNumber,
                );

                $this->fail('Expected a validation exception.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey(
                    'reference_number',
                    $exception->errors(),
                );
            }
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.000',
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_non_cash_reference_number_longer_than_150_characters(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);
        $sale = $this->createCart($user, $product, '2');

        try {
            app(SaleCheckoutService::class)->checkout(
                $user,
                $sale->id,
                $this->transferPaymentMethod->id,
                null,
                str_repeat('A', 151),
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'reference_number',
                $exception->errors(),
            );
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.000',
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_unknown_payment_method(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);
        $sale = $this->createCart($user, $product, '2');

        try {
            app(SaleCheckoutService::class)->checkout(
                $user,
                $sale->id,
                999999,
                null,
                'REF-001',
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'payment_method',
                $exception->errors(),
            );
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.000',
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_checkout_when_non_cash_payment_method_is_inactive(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);
        $sale = $this->createCart($user, $product, '2');

        $this->transferPaymentMethod->update([
            'is_active' => false,
        ]);

        try {
            app(SaleCheckoutService::class)->checkout(
                $user,
                $sale->id,
                $this->transferPaymentMethod->id,
                null,
                'TRF-001',
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'payment_method',
                $exception->errors(),
            );
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.000',
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_cash_payment_with_null_or_negative_received_amount(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);
        $sale = $this->createCart($user, $product, '2');

        foreach ([null, -1] as $receivedAmount) {
            try {
                app(SaleCheckoutService::class)->checkout(
                    $user,
                    $sale->id,
                    $this->cashPaymentMethod->id,
                    $receivedAmount,
                );

                $this->fail('Expected a validation exception.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey(
                    'received_amount',
                    $exception->errors(),
                );
            }
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.000',
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rolls_back_payment_and_stock_when_stock_movement_creation_fails(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock(
            $store,
            $product,
            '10.000',
            6000
        );

        $sale = $this->createCart($user, $product, '2');

        StockMovement::creating(function (): void {
            throw new RuntimeException('Simulated stock movement failure.');
        });

        try {
            app(SaleCheckoutService::class)->checkout(
                $user,
                $sale->id,
                $this->cashPaymentMethod->id,
                25000,
            );

            $this->fail('Expected a runtime exception.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Simulated stock movement failure.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
            'cashier_shift_id' => null,
            'subtotal' => 20000,
            'total_amount' => 20000,
            'completed_at' => null,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.000',
            'average_cost' => 6000,
        ]);

        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'unit_cost' => 6000,
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_checkout_without_an_active_shift(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);
        $sale = $this->createCart($user, $product, '2');

        $shiftService = app(CashierShiftService::class);

        $shift = $shiftService->getActiveShift($user);

        $this->assertNotNull($shift);

        $shift->update([
            'status' => CashierShift::STATUS_CLOSED,
        ]);

        $this->assertNull(
            $shiftService->getActiveShift($user)
        );

        try {
            $this->checkoutWithCash(
                $user,
                $sale->id,
                20000,
            );

            $this->fail('Checkout without an active shift was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shift', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
            'cashier_shift_id' => null,
            'completed_at' => null,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.000',
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_rejects_checkout_when_only_another_users_shift_is_open(): void
    {
        $store = $this->createStore();

        $user = $this->createUser($store);
        $otherUser = $this->createUser($store);

        $shiftService = app(CashierShiftService::class);

        $userShift = $shiftService->getActiveShift($user);
        $otherShift = $shiftService->getActiveShift($otherUser);

        $this->assertNotNull($userShift);
        $this->assertNotNull($otherShift);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $stock = $this->createStock($store, $product);
        $sale = $this->createCart($user, $product, '2');

        $userShift->update([
            'status' => CashierShift::STATUS_CLOSED,
        ]);

        $this->assertNull(
            $shiftService->getActiveShift($user)
        );

        $this->assertNotNull(
            $shiftService->getActiveShift($otherUser)
        );

        try {
            $this->checkoutWithCash(
                $user,
                $sale->id,
                20000,
            );

            $this->fail('Another users shift was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shift', $exception->errors());
        }

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $otherShift->id,
            'user_id' => $otherUser->id,
            'status' => CashierShift::STATUS_OPEN,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_DRAFT,
            'cashier_shift_id' => null,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stock->id,
            'quantity' => '10.000',
        ]);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_it_links_cash_and_non_cash_sales_to_the_active_shift(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $shiftService = app(CashierShiftService::class);
        $shift = $shiftService->getActiveShift($user);

        $this->assertNotNull($shift);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product);

        $cashSale = $this->createCart($user, $product, '2');

        $completedCashSale = $this->checkoutWithCash(
            $user,
            $cashSale->id,
            25000,
        );

        $transferSale = $this->createCart($user, $product, '1');

        $completedTransferSale = app(SaleCheckoutService::class)
            ->checkout(
                $user,
                $transferSale->id,
                $this->transferPaymentMethod->id,
                null,
                'TRF-SHIFT-001',
            );

        $this->assertSame(
            $shift->id,
            $completedCashSale->cashier_shift_id,
        );

        $this->assertSame(
            $shift->id,
            $completedTransferSale->cashier_shift_id,
        );

        $closedShift = $shiftService->close(
            $user,
            $shift->id,
            120000,
        );

        $this->assertSame(120000, $closedShift->expected_balance);
        $this->assertSame(120000, $closedShift->actual_balance);
        $this->assertSame(0, $closedShift->difference);

        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('stock_movements', 2);
    }
}
