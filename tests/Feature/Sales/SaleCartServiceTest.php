<?php

namespace Tests\Feature\Sales;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\Sales\SaleCartService;
use App\Services\Shifts\CashierShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SaleCartServiceTest extends TestCase
{
    use RefreshDatabase;

    private function createStore(array $attributes = []): Store
    {
        return Store::query()->create(array_merge([
            'name' => 'Test Store',
            'code' => 'TEST-STORE',
            'is_active' => true,
        ], $attributes));
    }

    private function createUser(
        Store $store,
        bool $openShift = true
    ): User {
        $role = Role::query()->firstOrCreate(
            ['slug' => 'cashier'],
            ['name' => 'Cashier']
        );

        $user = User::factory()->create([
            'store_id' => $store->id,
            'role_id' => $role->id,
        ]);

        if ($openShift) {
            app(CashierShiftService::class)->open($user, 0);
        }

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

    public function test_it_creates_a_new_draft_for_user_with_active_store(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $service = app(SaleCartService::class);

        $sale = $service->getOrCreateDraft($user);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'store_id' => $store->id,
            'user_id' => $user->id,
            'status' => Sale::STATUS_DRAFT,
            'subtotal' => 0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 0,
        ]);

        $this->assertNotEmpty($sale->invoice_number);

        $this->assertStringStartsWith(
            'INV-'.now()->format('Ymd').'-',
            $sale->invoice_number
        );
    }

    public function test_it_reuses_existing_draft_for_same_user_and_store(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $service = app(SaleCartService::class);

        $firstDraft = $service->getOrCreateDraft($user);
        $secondDraft = $service->getOrCreateDraft($user);

        $this->assertSame($firstDraft->id, $secondDraft->id);

        $this->assertDatabaseCount('sales', 1);
    }

    public function test_it_creates_new_draft_when_previous_draft_is_completed(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $service = app(SaleCartService::class);

        $firstDraft = $service->getOrCreateDraft($user);

        $firstDraft->update([
            'status' => Sale::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $secondDraft = $service->getOrCreateDraft($user);

        $this->assertNotSame($firstDraft->id, $secondDraft->id);

        $this->assertDatabaseCount('sales', 2);

        $this->assertDatabaseHas('sales', [
            'id' => $firstDraft->id,
            'status' => Sale::STATUS_COMPLETED,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $secondDraft->id,
            'status' => Sale::STATUS_DRAFT,
        ]);
    }

    public function test_it_rejects_user_without_assigned_store(): void
    {
        $user = User::factory()->create([
            'store_id' => null,
        ]);

        $service = app(SaleCartService::class);

        try {
            $service->getOrCreateDraft($user);

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('store', $exception->errors());
        }

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_it_rejects_user_with_inactive_store(): void
    {
        $store = $this->createStore([
            'code' => 'INACTIVE',
            'is_active' => false,
        ]);

        $user = $this->createUser($store, false);

        $service = app(SaleCartService::class);

        try {
            $service->getOrCreateDraft($user);

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('store', $exception->errors());
        }

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_it_adds_product_to_new_cart_item(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'name' => 'Test Product',
            'sku' => 'SKU-TEST-001',
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product, '10.000', 6000);

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '2');

        $this->assertDatabaseHas('sale_items', [
            'id' => $item->id,
            'product_id' => $product->id,
            'product_name' => 'Test Product',
            'sku' => 'SKU-TEST-001',
            'quantity' => '2.000',
            'unit_price' => 10000,
            'unit_cost' => 6000,
            'discount_amount' => 0,
            'subtotal' => 20000,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $item->sale_id,
            'subtotal' => 20000,
            'total_amount' => 20000,
        ]);
    }

    public function test_it_increases_quantity_when_same_product_is_added_again(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 12000,
        ]);

        $this->createStock($store, $product, '10.000', 7000);

        $service = app(SaleCartService::class);

        $firstItem = $service->addItem($user, $product->id, '2');
        $secondItem = $service->addItem($user, $product->id, '3');

        $this->assertSame($firstItem->id, $secondItem->id);

        $this->assertDatabaseCount('sale_items', 1);

        $this->assertDatabaseHas('sale_items', [
            'id' => $firstItem->id,
            'quantity' => '5.000',
            'subtotal' => 60000,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $firstItem->sale_id,
            'subtotal' => 60000,
            'total_amount' => 60000,
        ]);
    }

    public function test_it_supports_fractional_product_quantity(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product, '10.000', 5000);

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '1.250');

        $this->assertSame('1.250', $item->quantity);
        $this->assertSame(12500, $item->subtotal);
    }

    public function test_it_rejects_quantity_exceeding_available_stock(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct();

        $this->createStock($store, $product, '2.000');

        $service = app(SaleCartService::class);

        try {
            $service->addItem($user, $product->id, '3');

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
    }

    public function test_it_rejects_inactive_product(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'is_active' => false,
        ]);

        $this->createStock($store, $product);

        $service = app(SaleCartService::class);

        try {
            $service->addItem($user, $product->id, '1');

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('product', $exception->errors());
        }

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
    }

    public function test_it_rejects_product_without_inventory_stock_record(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct();

        $service = app(SaleCartService::class);

        try {
            $service->addItem($user, $product->id, '1');

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
    }

    public function test_it_updates_cart_item_quantity_and_recalculates_totals(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product, '10.000');

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '2');

        $updatedItem = $service->updateItem(
            $user,
            $item->id,
            '4'
        );

        $this->assertSame($item->id, $updatedItem->id);
        $this->assertSame('4.000', $updatedItem->quantity);
        $this->assertSame(40000, $updatedItem->subtotal);

        $this->assertDatabaseHas('sales', [
            'id' => $item->sale_id,
            'subtotal' => 40000,
            'total_amount' => 40000,
        ]);
    }

    public function test_it_rejects_updated_quantity_exceeding_available_stock(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product, '5.000');

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '2');

        try {
            $service->updateItem($user, $item->id, '6');

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseHas('sale_items', [
            'id' => $item->id,
            'quantity' => '2.000',
        ]);
    }

    public function test_it_rejects_updating_cart_item_when_product_becomes_inactive(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
            'is_active' => true,
        ]);

        $this->createStock($store, $product, '10.000');

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '2');

        // Simulate the product being deactivated after entering the cart.
        $product->update([
            'is_active' => false,
        ]);

        try {
            $service->updateItem($user, $item->id, '3');

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('product', $exception->errors());
        }

        // The original cart item and sale totals must remain unchanged.
        $this->assertDatabaseHas('sale_items', [
            'id' => $item->id,
            'quantity' => '2.000',
            'subtotal' => 20000,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $item->sale_id,
            'subtotal' => 20000,
            'total_amount' => 20000,
        ]);
    }

    public function test_it_rejects_updating_item_owned_by_another_user(): void
    {
        $store = $this->createStore();

        $firstUser = $this->createUser($store);
        $secondUser = $this->createUser($store);

        $product = $this->createProduct();

        $this->createStock($store, $product);

        $service = app(SaleCartService::class);

        $item = $service->addItem($firstUser, $product->id, '2');

        try {
            $service->updateItem($secondUser, $item->id, '3');

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('item', $exception->errors());
        }

        $this->assertDatabaseHas('sale_items', [
            'id' => $item->id,
            'quantity' => '2.000',
        ]);
    }

    public function test_it_removes_cart_item_and_recalculates_totals(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $firstProduct = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $secondProduct = $this->createProduct([
            'selling_price' => 20000,
        ]);

        $this->createStock($store, $firstProduct);
        $this->createStock($store, $secondProduct);

        $service = app(SaleCartService::class);

        $firstItem = $service->addItem($user, $firstProduct->id, '2');
        $service->addItem($user, $secondProduct->id, '1');

        $service->removeItem($user, $firstItem->id);

        $this->assertDatabaseMissing('sale_items', [
            'id' => $firstItem->id,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $firstItem->sale_id,
            'subtotal' => 20000,
            'total_amount' => 20000,
        ]);

        $this->assertDatabaseCount('sale_items', 1);
    }

    public function test_it_resets_totals_when_last_cart_item_is_removed(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 15000,
        ]);

        $this->createStock($store, $product);

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '2');

        $service->removeItem($user, $item->id);

        $this->assertDatabaseMissing('sale_items', [
            'id' => $item->id,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $item->sale_id,
            'subtotal' => 0,
            'total_amount' => 0,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $item->sale_id,
            'status' => Sale::STATUS_DRAFT,
        ]);
    }

    public function test_it_rejects_removing_item_owned_by_another_user(): void
    {
        $store = $this->createStore();

        $firstUser = $this->createUser($store);
        $secondUser = $this->createUser($store);

        $product = $this->createProduct();

        $this->createStock($store, $product);

        $service = app(SaleCartService::class);

        $item = $service->addItem($firstUser, $product->id, '2');

        try {
            $service->removeItem($secondUser, $item->id);

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('item', $exception->errors());
        }

        $this->assertDatabaseHas('sale_items', [
            'id' => $item->id,
            'quantity' => '2.000',
        ]);
    }

    public function test_it_updates_transaction_discount_and_recalculates_total(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 100000,
        ]);

        $this->createStock($store, $product);

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '2');

        $sale = $service->updateDiscount(
            $user,
            $item->sale_id,
            50000
        );

        $this->assertSame(50000, $sale->discount_amount);
        $this->assertSame(200000, $sale->subtotal);
        $this->assertSame(150000, $sale->total_amount);
    }

    public function test_it_rejects_discount_exceeding_subtotal(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product);

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '2');

        try {
            $service->updateDiscount(
                $user,
                $item->sale_id,
                30000
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('discount', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $item->sale_id,
            'discount_amount' => 0,
            'total_amount' => 20000,
        ]);
    }

    public function test_it_rejects_negative_transaction_discount(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $service = app(SaleCartService::class);

        $sale = $service->getOrCreateDraft($user);

        try {
            $service->updateDiscount($user, $sale->id, -1000);

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('discount', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'discount_amount' => 0,
        ]);
    }

    public function test_it_recalculates_total_when_item_is_updated_with_discount(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product);

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '5');

        $service->updateDiscount($user, $item->sale_id, 10000);

        $service->updateItem($user, $item->id, '3');

        $this->assertDatabaseHas('sales', [
            'id' => $item->sale_id,
            'subtotal' => 30000,
            'discount_amount' => 10000,
            'total_amount' => 20000,
        ]);
    }

    public function test_it_adjusts_discount_when_subtotal_becomes_lower_than_discount(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product);

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '10');

        $service->updateDiscount($user, $item->sale_id, 80000);

        $service->updateItem($user, $item->id, '5');

        $this->assertDatabaseHas('sales', [
            'id' => $item->sale_id,
            'subtotal' => 50000,
            'discount_amount' => 50000,
            'total_amount' => 0,
        ]);
    }

    public function test_it_rejects_updating_discount_on_another_users_sale(): void
    {
        $store = $this->createStore();

        $firstUser = $this->createUser($store);
        $secondUser = $this->createUser($store);

        $service = app(SaleCartService::class);

        $sale = $service->getOrCreateDraft($firstUser);

        try {
            $service->updateDiscount($secondUser, $sale->id, 1000);

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'discount_amount' => 0,
        ]);
    }

    public function test_it_adds_remaining_fractional_stock_when_quantity_is_omitted(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 15000,
        ]);

        $this->createStock($store, $product, '0.500');

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id);

        $this->assertSame('0.500', $item->quantity);
        $this->assertSame(7500, $item->subtotal);

        $this->assertDatabaseHas('sale_items', [
            'id' => $item->id,
            'quantity' => '0.500',
            'subtotal' => 7500,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $item->sale_id,
            'subtotal' => 7500,
            'total_amount' => 7500,
        ]);
    }

    public function test_it_adds_one_unit_when_quantity_is_omitted_and_stock_is_above_one(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product, '2.500');

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id);

        $this->assertSame('1.000', $item->quantity);
        $this->assertSame(10000, $item->subtotal);
    }

    public function test_it_adds_only_remaining_stock_when_product_is_added_repeatedly(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product, '1.500');

        $service = app(SaleCartService::class);

        $firstItem = $service->addItem($user, $product->id);
        $secondItem = $service->addItem($user, $product->id);

        $this->assertSame($firstItem->id, $secondItem->id);
        $this->assertSame('1.500', $secondItem->quantity);
        $this->assertSame(15000, $secondItem->subtotal);

        $this->assertDatabaseCount('sale_items', 1);

        $this->assertDatabaseHas('sales', [
            'id' => $firstItem->sale_id,
            'subtotal' => 15000,
            'total_amount' => 15000,
        ]);
    }

    public function test_it_rejects_adding_product_when_no_remaining_stock_is_available(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product, '1.000');

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id);

        try {
            $service->addItem($user, $product->id);

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseHas('sale_items', [
            'id' => $item->id,
            'quantity' => '1.000',
        ]);

        $this->assertDatabaseCount('sale_items', 1);
    }

    public function test_it_assigns_customer_to_users_draft(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);
        $customer = Customer::factory()->create();

        $service = app(SaleCartService::class);

        $sale = $service->getOrCreateDraft($user);

        $updatedSale = $service->setCustomer(
            $user,
            $sale->id,
            $customer->id
        );

        $this->assertSame($customer->id, $updatedSale->customer_id);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => $customer->id,
            'status' => Sale::STATUS_DRAFT,
        ]);
    }

    public function test_it_removes_customer_from_users_draft(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);
        $customer = Customer::factory()->create();

        $service = app(SaleCartService::class);

        $sale = $service->getOrCreateDraft($user);

        $service->setCustomer($user, $sale->id, $customer->id);

        $updatedSale = $service->setCustomer(
            $user,
            $sale->id,
            null
        );

        $this->assertNull($updatedSale->customer_id);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => null,
        ]);
    }

    public function test_it_rejects_assigning_nonexistent_customer(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $service = app(SaleCartService::class);

        $sale = $service->getOrCreateDraft($user);

        try {
            $service->setCustomer($user, $sale->id, 999999);

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('customer', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => null,
        ]);
    }

    public function test_it_rejects_assigning_customer_to_another_users_draft(): void
    {
        $store = $this->createStore();

        $firstUser = $this->createUser($store);
        $secondUser = $this->createUser($store);
        $customer = Customer::factory()->create();

        $service = app(SaleCartService::class);

        $sale = $service->getOrCreateDraft($firstUser);

        try {
            $service->setCustomer(
                $secondUser,
                $sale->id,
                $customer->id
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => null,
        ]);
    }

    public function test_it_rejects_assigning_customer_to_completed_sale(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);
        $customer = Customer::factory()->create();

        $service = app(SaleCartService::class);

        $sale = $service->getOrCreateDraft($user);

        $sale->update([
            'status' => Sale::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        try {
            $service->setCustomer(
                $user,
                $sale->id,
                $customer->id
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale', $exception->errors());
        }

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => null,
            'status' => Sale::STATUS_COMPLETED,
        ]);
    }

    public function test_it_rejects_cart_mutations_without_active_shift(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store);

        $product = $this->createProduct([
            'selling_price' => 10000,
        ]);

        $this->createStock($store, $product, '10.000');

        $service = app(SaleCartService::class);

        $item = $service->addItem($user, $product->id, '2');
        $saleId = $item->sale_id;

        $shift = CashierShift::query()
            ->where('user_id', $user->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->firstOrFail();

        $shift->update([
            'status' => CashierShift::STATUS_CLOSED,
        ]);

        $this->assertNull(
            app(CashierShiftService::class)->getActiveShift($user)
        );

        $operations = [
            'add_item' => fn () => $service->addItem(
                $user,
                $product->id,
                '1'
            ),

            'update_item' => fn () => $service->updateItem(
                $user,
                $item->id,
                '3'
            ),

            'remove_item' => fn () => $service->removeItem(
                $user,
                $item->id
            ),

            'update_discount' => fn () => $service->updateDiscount(
                $user,
                $saleId,
                1000
            ),

            'set_customer' => fn () => $service->setCustomer(
                $user,
                $saleId,
                null
            ),
        ];

        foreach ($operations as $operation => $callback) {
            try {
                $callback();

                $this->fail(
                    "Expected {$operation} to be rejected without an active shift."
                );
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey(
                    'shift',
                    $exception->errors(),
                    "Expected {$operation} to fail because no active shift exists."
                );
            }
        }

        $this->assertDatabaseHas('sale_items', [
            'id' => $item->id,
            'quantity' => '2.000',
            'subtotal' => 20000,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'subtotal' => 20000,
            'discount_amount' => 0,
            'total_amount' => 20000,
        ]);
    }

    public function test_it_creates_draft_without_active_cashier_shift(): void
    {
        $store = $this->createStore();
        $user = $this->createUser($store, false);

        $sale = app(SaleCartService::class)->getOrCreateDraft($user);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'user_id' => $user->id,
            'store_id' => $store->id,
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->assertDatabaseCount('cashier_shifts', 0);
    }
}
