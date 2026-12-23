<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesDetailTest extends TestCase
{
    use RefreshDatabase;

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

    private function createSale(
        Store $store,
        User $user,
        string $invoiceNumber,
        array $attributes = [],
    ): Sale {
        return Sale::create(array_merge([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'invoice_number' => $invoiceNumber,
            'transaction_date' => now(),
            'status' => Sale::STATUS_COMPLETED,
            'subtotal' => 15000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 15000,
            'completed_at' => now(),
        ], $attributes));
    }

    public function test_owner_can_view_sales_from_current_store(): void
    {
        $storeA = Store::factory()->create();
        $storeB = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $storeA);
        $cashierA = $this->createUserWithRole('cashier', $storeA);
        $ownerB = $this->createUserWithRole('owner', $storeB);

        $saleA = $this->createSale(
            $storeA,
            $cashierA,
            'INV-STORE-A-001',
        );

        $saleB = $this->createSale(
            $storeB,
            $ownerB,
            'INV-STORE-B-001',
        );

        $this->actingAs($owner);

        $this->get(route('pos.sales.show', $saleA))
            ->assertOk()
            ->assertSee('INV-STORE-A-001');

        $this->get(route('pos.sales.show', $saleB))
            ->assertNotFound();
    }

    public function test_admin_can_view_sales_from_current_store(): void
    {
        $store = Store::factory()->create();

        $admin = $this->createUserWithRole('admin', $store);
        $cashier = $this->createUserWithRole('cashier', $store);

        $sale = $this->createSale(
            $store,
            $cashier,
            'INV-ADMIN-ACCESS-001',
        );

        $this->actingAs($admin);

        $this->get(route('pos.sales.show', $sale))
            ->assertOk()
            ->assertSee('INV-ADMIN-ACCESS-001');
    }

    public function test_cashier_can_view_own_sale(): void
    {
        $store = Store::factory()->create();

        $cashier = $this->createUserWithRole('cashier', $store);

        $sale = $this->createSale(
            $store,
            $cashier,
            'INV-CASHIER-OWN-001',
        );

        $this->actingAs($cashier);

        $this->get(route('pos.sales.show', $sale))
            ->assertOk()
            ->assertSee('INV-CASHIER-OWN-001');
    }

    public function test_cashier_cannot_view_another_cashiers_sale(): void
    {
        $store = Store::factory()->create();

        $cashierA = $this->createUserWithRole('cashier', $store);
        $cashierB = $this->createUserWithRole('cashier', $store);

        $sale = $this->createSale(
            $store,
            $cashierB,
            'INV-CASHIER-OTHER-001',
        );

        $this->actingAs($cashierA);

        $this->get(route('pos.sales.show', $sale))
            ->assertNotFound();
    }

    public function test_user_cannot_view_sale_from_another_store(): void
    {
        $storeA = Store::factory()->create();
        $storeB = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $storeA);
        $cashier = $this->createUserWithRole('cashier', $storeB);

        $sale = $this->createSale(
            $storeB,
            $cashier,
            'INV-OTHER-STORE-001',
        );

        $this->actingAs($owner);

        $this->get(route('pos.sales.show', $sale))
            ->assertNotFound();
    }

    public function test_completed_sale_displays_item_and_payment_information(): void
    {
        $store = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $store);

        $sale = $this->createSale(
            $store,
            $owner,
            'INV-COMPLETED-001',
        );

        $product = Product::factory()->create([
            'name' => 'Test Product',
            'sku' => 'SKU-TEST-001',
            'purchase_price' => 10000,
            'selling_price' => 15000,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => 'Test Product',
            'sku' => 'SKU-TEST-001',
            'quantity' => '1.000',
            'unit_price' => 15000,
            'unit_cost' => 10000,
            'discount_amount' => 0,
            'subtotal' => 15000,
        ]);

        $paymentMethod = PaymentMethod::create([
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);

        Payment::create([
            'sale_id' => $sale->id,
            'payment_method_id' => $paymentMethod->id,
            'amount' => 15000,
            'received_amount' => 20000,
            'change_amount' => 5000,
            'status' => Payment::STATUS_PAID,
            'paid_at' => now(),
        ]);

        $this->actingAs($owner);

        $this->get(route('pos.sales.show', $sale))
            ->assertOk()
            ->assertSee('INV-COMPLETED-001')
            ->assertSee('Test Product')
            ->assertSee('SKU-TEST-001')
            ->assertSee('Cash')
            ->assertSee('paid')
            ->assertSee('Rp15.000')
            ->assertSee('Rp20.000')
            ->assertSee('Rp5.000');
    }

    public function test_draft_sale_displays_unpaid_information(): void
    {
        $store = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $store);

        $sale = $this->createSale(
            $store,
            $owner,
            'INV-DRAFT-001',
            [
                'status' => Sale::STATUS_DRAFT,
                'subtotal' => 0,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'total_amount' => 0,
                'completed_at' => null,
            ],
        );

        $this->actingAs($owner);

        $this->get(route('pos.sales.show', $sale))
            ->assertOk()
            ->assertSee('INV-DRAFT-001')
            ->assertSee('Draft')
            ->assertSee('This transaction has not been paid yet.')
            ->assertDontSee('Cash Received')
            ->assertDontSee('Reference Number');
    }

    public function test_sale_detail_displays_customer_information(): void
    {
        $store = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $store);

        $customer = Customer::factory()->create([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi@example.com',
        ]);

        $sale = $this->createSale(
            $store,
            $owner,
            'INV-CUSTOMER-001',
            [
                'customer_id' => $customer->id,
            ],
        );

        $this->actingAs($owner);

        $this->get(route('pos.sales.show', $sale))
            ->assertOk()
            ->assertSee('Customer Information')
            ->assertSee('Budi Santoso')
            ->assertSee('081234567890')
            ->assertSee('budi@example.com');
    }

    public function test_sale_detail_displays_walk_in_customer_when_customer_is_null(): void
    {
        $store = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $store);

        $sale = $this->createSale(
            $store,
            $owner,
            'INV-WALK-IN-001',
            [
                'customer_id' => null,
            ],
        );

        $this->actingAs($owner);

        $this->get(route('pos.sales.show', $sale))
            ->assertOk()
            ->assertSee('Customer Information')
            ->assertSee('Walk-in Customer');
    }

    public function test_guest_cannot_access_sales_detail(): void
    {
        $store = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $store);

        $sale = $this->createSale(
            $store,
            $owner,
            'INV-GUEST-001',
        );

        $this->get(route('pos.sales.show', $sale))
            ->assertRedirect(route('login'));
    }
}
