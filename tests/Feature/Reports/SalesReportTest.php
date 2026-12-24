<?php

namespace Tests\Feature\Reports;

use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $owner;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::factory()->create([
            'is_active' => true,
        ]);

        $this->owner = $this->createUserWithRole(
            'owner',
            $this->store
        );

        $this->cashier = $this->createUserWithRole(
            'cashier',
            $this->store
        );
    }

    private function createUserWithRole(
        string $roleSlug,
        Store $store,
        array $attributes = []
    ): User {
        $role = Role::query()->firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => ucfirst($roleSlug)]
        );

        return User::factory()->create(array_merge([
            'role_id' => $role->id,
            'store_id' => $store->id,
            'email_verified_at' => now(),
        ], $attributes));
    }

    private function createSale(
        Store $store,
        User $user,
        string $invoiceNumber,
        string $transactionDate,
        int $totalAmount,
        string $status = Sale::STATUS_COMPLETED
    ): Sale {
        return Sale::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'invoice_number' => $invoiceNumber,
            'transaction_date' => $transactionDate,
            'status' => $status,
            'subtotal' => $totalAmount,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => $totalAmount,
        ]);
    }

    public function test_owner_can_access_sales_report(): void
    {
        $this->actingAs($this->owner)
            ->get(route('reports.sales.index'))
            ->assertOk()
            ->assertSee('Sales Report')
            ->assertSee('Total Transactions')
            ->assertSee('Gross Sales')
            ->assertSee('Total Returns')
            ->assertSee('Net Sales')
            ->assertSee('Average Transaction')
            ->assertSee('Daily Sales Breakdown');
    }

    public function test_admin_cannot_access_sales_report(): void
    {
        $admin = $this->createUserWithRole(
            'admin',
            $this->store
        );

        $this->actingAs($admin)
            ->get(route('reports.sales.index'))
            ->assertForbidden();
    }

    public function test_cashier_cannot_access_sales_report(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('reports.sales.index'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.sales.index'))
            ->assertRedirect(route('login'));
    }

    public function test_owner_can_filter_report_by_date_range(): void
    {
        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-REPORT-BEFORE',
            '2026-12-19 10:00:00',
            100000
        );

        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-REPORT-INSIDE',
            '2026-12-20 10:00:00',
            75000
        );

        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-REPORT-AFTER',
            '2026-12-21 10:00:00',
            125000
        );

        Volt::actingAs($this->owner);

        Volt::test('pages.reports.sales.index')
            ->set('dateFrom', '2026-12-20')
            ->set('dateTo', '2026-12-20')
            ->assertSee('20 Dec 2026')
            ->assertDontSee('19 Dec 2026')
            ->assertDontSee('21 Dec 2026')
            ->assertSee('Rp75.000')
            ->assertDontSee('Rp100.000')
            ->assertDontSee('Rp125.000');
    }

    public function test_owner_can_filter_report_by_cashier(): void
    {
        $otherCashier = $this->createUserWithRole(
            'cashier',
            $this->store
        );

        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-REPORT-CASHIER-A',
            '2026-12-20 10:00:00',
            75000
        );

        $this->createSale(
            $this->store,
            $otherCashier,
            'INV-REPORT-CASHIER-B',
            '2026-12-20 11:00:00',
            125000
        );

        Volt::actingAs($this->owner);

        Volt::test('pages.reports.sales.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->assertSee('Rp200.000')
            ->set('cashierId', (string) $this->cashier->id)
            ->assertSee('Rp75.000')
            ->assertDontSee('Rp200.000')
            ->assertDontSee('Rp125.000');
    }

    public function test_report_only_contains_sales_from_current_store(): void
    {
        $otherStore = Store::factory()->create([
            'is_active' => true,
        ]);

        $otherCashier = $this->createUserWithRole(
            'cashier',
            $otherStore,
            ['name' => 'Other Store Cashier']
        );

        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-REPORT-CURRENT-STORE',
            '2026-12-20 10:00:00',
            75000
        );

        $this->createSale(
            $otherStore,
            $otherCashier,
            'INV-REPORT-OTHER-STORE',
            '2026-12-20 10:00:00',
            500000
        );

        Volt::actingAs($this->owner);

        Volt::test('pages.reports.sales.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->assertSee('Rp75.000')
            ->assertDontSee('Rp500.000')
            ->assertDontSee('Other Store Cashier');
    }

    public function test_owner_cannot_filter_by_another_stores_cashier(): void
    {
        $otherStore = Store::factory()->create([
            'is_active' => true,
        ]);

        $otherCashier = $this->createUserWithRole(
            'cashier',
            $otherStore
        );

        $this->createSale(
            $otherStore,
            $otherCashier,
            'INV-REPORT-OTHER-CASHIER',
            '2026-12-20 10:00:00',
            500000
        );

        Volt::actingAs($this->owner);

        Volt::test('pages.reports.sales.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->set('cashierId', (string) $otherCashier->id)
            ->assertSee(
                'Select a valid date range and cashier to view the report.'
            )
            ->assertDontSee('Rp500.000')
            ->assertDontSee('Daily Sales Breakdown');
    }

    public function test_report_rejects_invalid_date_range(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.reports.sales.index')
            ->set('dateFrom', '2026-12-25')
            ->set('dateTo', '2026-12-20')
            ->assertSee(
                'Select a valid date range and cashier to view the report.'
            )
            ->assertDontSee('Daily Sales Breakdown');
    }

    public function test_report_rejects_missing_date(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.reports.sales.index')
            ->set('dateFrom', null)
            ->assertSee(
                'Select a valid date range and cashier to view the report.'
            )
            ->assertDontSee('Daily Sales Breakdown');
    }

    public function test_owner_can_reset_report_filters(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.reports.sales.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->set('cashierId', (string) $this->cashier->id)
            ->call('resetFilters')
            ->assertSet(
                'dateFrom',
                now()->startOfMonth()->toDateString()
            )
            ->assertSet('dateTo', now()->toDateString())
            ->assertSet('cashierId', '');
    }

    public function test_report_displays_empty_state_when_no_sales_exist(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.reports.sales.index')
            ->assertSee('No sales report data found.')
            ->assertSee('Rp0');
    }
}
