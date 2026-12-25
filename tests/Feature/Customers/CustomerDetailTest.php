<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerDetailTest extends TestCase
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
        Customer $customer,
        string $invoiceNumber,
        array $attributes = [],
    ): Sale {
        return Sale::create(array_merge([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'customer_id' => $customer->id,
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

    public function test_owner_can_view_customer_detail(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $customer = Customer::factory()->create([
            'name' => 'Budi Santoso',
        ]);

        $this->actingAs($owner);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Customer Detail')
            ->assertSee('Budi Santoso');
    }

    public function test_admin_can_view_customer_detail(): void
    {
        $store = Store::factory()->create();
        $admin = $this->createUserWithRole('admin', $store);

        $customer = Customer::factory()->create();

        $this->actingAs($admin);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Customer Detail');
    }

    public function test_cashier_cannot_view_customer_detail(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->createUserWithRole('cashier', $store);

        $customer = Customer::factory()->create();

        $this->actingAs($cashier);

        $this->get(route('customers.show', $customer))
            ->assertForbidden();
    }

    public function test_guest_cannot_view_customer_detail(): void
    {
        $customer = Customer::factory()->create();

        $this->get(route('customers.show', $customer))
            ->assertRedirect(route('login'));
    }

    public function test_missing_customer_returns_not_found(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $this->actingAs($owner);

        $this->get(route('customers.show', 999999))
            ->assertNotFound();
    }

    public function test_customer_detail_displays_customer_information(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $customer = Customer::factory()->create([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi@example.com',
            'address' => 'Purwokerto',
            'notes' => 'Regular customer',
        ]);

        $this->actingAs($owner);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('081234567890')
            ->assertSee('budi@example.com')
            ->assertSee('Purwokerto')
            ->assertSee('Regular customer');
    }

    public function test_customer_detail_only_displays_sales_from_current_store(): void
    {
        $storeA = Store::factory()->create();
        $storeB = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $storeA);
        $cashierB = $this->createUserWithRole('cashier', $storeB);

        $customer = Customer::factory()->create();

        $this->createSale(
            $storeA,
            $owner,
            $customer,
            'INV-CUSTOMER-STORE-A',
        );

        $this->createSale(
            $storeB,
            $cashierB,
            $customer,
            'INV-CUSTOMER-STORE-B',
        );

        $this->actingAs($owner);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('INV-CUSTOMER-STORE-A')
            ->assertDontSee('INV-CUSTOMER-STORE-B');
    }

    public function test_customer_detail_counts_all_transaction_statuses(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $customer = Customer::factory()->create();

        $this->createSale(
            $store,
            $owner,
            $customer,
            'INV-CUSTOMER-COMPLETED',
            [
                'status' => Sale::STATUS_COMPLETED,
                'total_amount' => 15000,
            ],
        );

        $this->createSale(
            $store,
            $owner,
            $customer,
            'INV-CUSTOMER-DRAFT',
            [
                'status' => Sale::STATUS_DRAFT,
                'total_amount' => 0,
                'completed_at' => null,
            ],
        );

        $this->actingAs($owner);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Total Transactions')
            ->assertSee('INV-CUSTOMER-COMPLETED')
            ->assertSee('INV-CUSTOMER-DRAFT');
    }

    public function test_customer_detail_sums_only_completed_sales(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $customer = Customer::factory()->create();

        $this->createSale(
            $store,
            $owner,
            $customer,
            'INV-CUSTOMER-TOTAL-001',
            [
                'status' => Sale::STATUS_COMPLETED,
                'total_amount' => 15000,
            ],
        );

        $this->createSale(
            $store,
            $owner,
            $customer,
            'INV-CUSTOMER-TOTAL-002',
            [
                'status' => Sale::STATUS_COMPLETED,
                'total_amount' => 25000,
            ],
        );

        $this->createSale(
            $store,
            $owner,
            $customer,
            'INV-CUSTOMER-TOTAL-DRAFT',
            [
                'status' => Sale::STATUS_DRAFT,
                'total_amount' => 50000,
                'completed_at' => null,
            ],
        );

        $this->actingAs($owner);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Completed Sales')
            ->assertSee('Rp40.000')
            ->assertDontSee('Rp90.000');
    }

    public function test_customer_detail_links_to_sales_detail(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $customer = Customer::factory()->create();

        $sale = $this->createSale(
            $store,
            $owner,
            $customer,
            'INV-CUSTOMER-LINK-001',
        );

        $this->actingAs($owner);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('INV-CUSTOMER-LINK-001')
            ->assertSee(route('pos.sales.show', $sale), false);
    }
}
