<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SalesHistoryTest extends TestCase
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
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 100000,
        ], $attributes));
    }

    public function test_owner_can_view_all_sales_from_current_store(): void
    {
        $storeA = Store::factory()->create();
        $storeB = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $storeA);
        $cashierA = $this->createUserWithRole('cashier', $storeA);
        $ownerB = $this->createUserWithRole('owner', $storeB);

        $this->createSale(
            $storeA,
            $owner,
            'INV-OWNER-001',
        );

        $this->createSale(
            $storeA,
            $cashierA,
            'INV-CASHIER-A-001',
        );

        $this->createSale(
            $storeB,
            $ownerB,
            'INV-STORE-B-001',
        );

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.index')
            ->assertSee('INV-OWNER-001')
            ->assertSee('INV-CASHIER-A-001')
            ->assertDontSee('INV-STORE-B-001');
    }

    public function test_owner_can_filter_sales_by_cashier(): void
    {
        $store = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $store);
        $cashierA = $this->createUserWithRole('cashier', $store);
        $cashierB = $this->createUserWithRole('cashier', $store);

        $this->createSale(
            $store,
            $cashierA,
            'INV-CASHIER-A-001',
        );

        $this->createSale(
            $store,
            $cashierB,
            'INV-CASHIER-B-001',
        );

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.index')
            ->assertSee('INV-CASHIER-A-001')
            ->assertSee('INV-CASHIER-B-001')
            ->set('cashierId', (string) $cashierA->id)
            ->assertSee('INV-CASHIER-A-001')
            ->assertDontSee('INV-CASHIER-B-001');
    }

    public function test_cashier_can_only_view_own_sales(): void
    {
        $store = Store::factory()->create();

        $cashierA = $this->createUserWithRole('cashier', $store);
        $cashierB = $this->createUserWithRole('cashier', $store);

        $this->createSale(
            $store,
            $cashierA,
            'INV-CASHIER-A-001',
        );

        $this->createSale(
            $store,
            $cashierB,
            'INV-CASHIER-B-001',
        );

        Volt::actingAs($cashierA);

        Volt::test('pages.sales.history.index')
            ->assertSee('INV-CASHIER-A-001')
            ->assertDontSee('INV-CASHIER-B-001')
            ->assertDontSee('All Cashiers');
    }

    public function test_cashier_cannot_view_another_cashiers_sales_by_changing_filter(): void
    {
        $store = Store::factory()->create();

        $cashierA = $this->createUserWithRole('cashier', $store);
        $cashierB = $this->createUserWithRole('cashier', $store);

        $this->createSale(
            $store,
            $cashierA,
            'INV-CASHIER-A-001',
        );

        $this->createSale(
            $store,
            $cashierB,
            'INV-CASHIER-B-001',
        );

        Volt::actingAs($cashierA);

        Volt::test('pages.sales.history.index')
            ->set('cashierId', (string) $cashierB->id)
            ->assertSee('INV-CASHIER-A-001')
            ->assertDontSee('INV-CASHIER-B-001');
    }

    public function test_cashier_dropdown_only_contains_cashiers_from_current_store(): void
    {
        $storeA = Store::factory()->create();
        $storeB = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $storeA);
        $cashierA = $this->createUserWithRole('cashier', $storeA);
        $cashierB = $this->createUserWithRole('cashier', $storeB);

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.index')
            ->assertSee($cashierA->name)
            ->assertDontSee($cashierB->name);
    }

    public function test_admin_can_view_sales_from_current_store(): void
    {
        $store = Store::factory()->create();

        $admin = $this->createUserWithRole('admin', $store);
        $cashier = $this->createUserWithRole('cashier', $store);

        $this->createSale(
            $store,
            $cashier,
            'INV-ADMIN-ACCESS-001',
        );

        Volt::actingAs($admin);

        Volt::test('pages.sales.history.index')
            ->assertSee('INV-ADMIN-ACCESS-001');
    }

    public function test_owner_can_search_sales_by_invoice_number(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createSale($store, $owner, 'INV-SEARCH-001');
        $this->createSale($store, $owner, 'INV-OTHER-002');

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.index')
            ->set('search', 'SEARCH-001')
            ->assertSee('INV-SEARCH-001')
            ->assertDontSee('INV-OTHER-002');
    }

    public function test_owner_can_filter_sales_by_status(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createSale(
            $store,
            $owner,
            'INV-STATUS-COMPLETED',
            ['status' => Sale::STATUS_COMPLETED],
        );

        $this->createSale(
            $store,
            $owner,
            'INV-STATUS-DRAFT',
            ['status' => Sale::STATUS_DRAFT],
        );

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.index')
            ->assertSee('INV-STATUS-COMPLETED')
            ->assertSee('INV-STATUS-DRAFT')
            ->set('status', Sale::STATUS_DRAFT)
            ->assertSee('INV-STATUS-DRAFT')
            ->assertDontSee('INV-STATUS-COMPLETED');
    }

    public function test_owner_can_filter_sales_from_start_date(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createSale(
            $store,
            $owner,
            'INV-BEFORE-FROM',
            ['transaction_date' => Carbon::parse('2026-12-19 10:00:00')],
        );

        $this->createSale(
            $store,
            $owner,
            'INV-ON-FROM',
            ['transaction_date' => Carbon::parse('2026-12-20 10:00:00')],
        );

        $this->createSale(
            $store,
            $owner,
            'INV-AFTER-FROM',
            ['transaction_date' => Carbon::parse('2026-12-21 10:00:00')],
        );

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.index')
            ->set('dateFrom', '2026-12-20')
            ->assertDontSee('INV-BEFORE-FROM')
            ->assertSee('INV-ON-FROM')
            ->assertSee('INV-AFTER-FROM');
    }

    public function test_owner_can_filter_sales_until_end_date(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $this->createSale(
            $store,
            $owner,
            'INV-BEFORE-TO',
            ['transaction_date' => Carbon::parse('2026-12-19 10:00:00')],
        );

        $this->createSale(
            $store,
            $owner,
            'INV-ON-TO',
            ['transaction_date' => Carbon::parse('2026-12-20 10:00:00')],
        );

        $this->createSale(
            $store,
            $owner,
            'INV-AFTER-TO',
            ['transaction_date' => Carbon::parse('2026-12-21 10:00:00')],
        );

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.index')
            ->set('dateTo', '2026-12-20')
            ->assertSee('INV-BEFORE-TO')
            ->assertSee('INV-ON-TO')
            ->assertDontSee('INV-AFTER-TO');
    }

    public function test_owner_can_reset_all_sales_history_filters(): void
    {
        $store = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $store);
        $cashierA = $this->createUserWithRole('cashier', $store);
        $cashierB = $this->createUserWithRole('cashier', $store);

        $this->createSale(
            $store,
            $cashierA,
            'INV-RESET-A',
            [
                'status' => Sale::STATUS_DRAFT,
                'transaction_date' => Carbon::parse('2026-12-20 10:00:00'),
            ],
        );

        $this->createSale(
            $store,
            $cashierB,
            'INV-RESET-B',
            [
                'status' => Sale::STATUS_COMPLETED,
                'transaction_date' => Carbon::parse('2026-12-21 10:00:00'),
            ],
        );

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.index')
            ->set('search', 'RESET-A')
            ->set('status', Sale::STATUS_DRAFT)
            ->set('dateFrom', '2026-12-20')
            ->set('dateTo', '2026-12-20')
            ->set('cashierId', (string) $cashierA->id)
            ->assertSee('INV-RESET-A')
            ->assertDontSee('INV-RESET-B')
            ->call('resetFilters')
            ->assertSet('search', '')
            ->assertSet('status', '')
            ->assertSet('dateFrom', null)
            ->assertSet('dateTo', null)
            ->assertSet('cashierId', '')
            ->assertSee('INV-RESET-A')
            ->assertSee('INV-RESET-B');
    }

    public function test_sales_history_displays_customer_name(): void
    {
        $store = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $store);

        $customer = Customer::factory()->create([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi@example.com',
        ]);

        $this->createSale(
            $store,
            $owner,
            'INV-HISTORY-CUSTOMER-001',
            [
                'customer_id' => $customer->id,
            ],
        );

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.index')
            ->assertSee('INV-HISTORY-CUSTOMER-001')
            ->assertSee('Budi Santoso');
    }

    public function test_sales_history_displays_walk_in_customer(): void
    {
        $store = Store::factory()->create();

        $owner = $this->createUserWithRole('owner', $store);

        $this->createSale(
            $store,
            $owner,
            'INV-HISTORY-WALK-IN-001',
            [
                'customer_id' => null,
            ],
        );

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.index')
            ->assertSee('INV-HISTORY-WALK-IN-001')
            ->assertSee('Walk-in Customer');
    }

    public function test_sales_detail_displays_cash_payment_information(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $sale = $this->createSale(
            $store,
            $owner,
            'INV-HISTORY-CASH-001',
        );

        $cash = PaymentMethod::query()->create([
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);

        Payment::query()->create([
            'sale_id' => $sale->id,
            'payment_method_id' => $cash->id,
            'amount' => 100000,
            'received_amount' => 120000,
            'change_amount' => 20000,
            'status' => Payment::STATUS_PAID,
            'reference_number' => null,
            'paid_at' => now(),
        ]);

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.show', [
            'sale' => $sale,
        ])
            ->assertSee('INV-HISTORY-CASH-001')
            ->assertSee('Payment Information')
            ->assertSee('Cash')
            ->assertSee('Cash Received')
            ->assertSee('Change')
            ->assertSee('Rp120.000')
            ->assertSee('Rp20.000')
            ->assertDontSee('Reference Number');
    }

    public function test_sales_detail_displays_non_cash_payment_reference(): void
    {
        $store = Store::factory()->create();
        $owner = $this->createUserWithRole('owner', $store);

        $sale = $this->createSale(
            $store,
            $owner,
            'INV-HISTORY-TRANSFER-001',
        );

        $transfer = PaymentMethod::query()->create([
            'name' => 'Transfer',
            'code' => 'transfer',
            'is_active' => true,
        ]);

        Payment::query()->create([
            'sale_id' => $sale->id,
            'payment_method_id' => $transfer->id,
            'amount' => 100000,
            'received_amount' => null,
            'change_amount' => 0,
            'status' => Payment::STATUS_PAID,
            'reference_number' => 'TRF-HISTORY-001',
            'paid_at' => now(),
        ]);

        Volt::actingAs($owner);

        Volt::test('pages.sales.history.show', [
            'sale' => $sale,
        ])
            ->assertSee('INV-HISTORY-TRANSFER-001')
            ->assertSee('Payment Information')
            ->assertSee('Transfer')
            ->assertSee('Amount Paid')
            ->assertSee('Rp100.000')
            ->assertSee('Reference Number')
            ->assertSee('TRF-HISTORY-001')
            ->assertDontSee('Cash Received')
            ->assertDontSee('Change');
    }

    public function test_guest_cannot_access_sales_history(): void
    {
        $response = $this->get(route('pos.sales.index'));

        $response->assertRedirect(route('login'));
    }
}
