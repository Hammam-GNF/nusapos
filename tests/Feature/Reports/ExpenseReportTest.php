<?php

namespace Tests\Feature\Reports;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ExpenseReportTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $owner;

    private User $cashier;

    private ExpenseCategory $category;

    private PaymentMethod $paymentMethod;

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

        $this->category = ExpenseCategory::create([
            'store_id' => $this->store->id,
            'name' => 'Internet',
            'is_active' => true,
        ]);

        $this->paymentMethod = PaymentMethod::create([
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);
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

    private function createExpense(
        array $attributes = []
    ): Expense {
        return Expense::query()->create(array_merge([
            'store_id' => $this->store->id,
            'expense_category_id' => $this->category->id,
            'payment_method_id' => $this->paymentMethod->id,
            'created_by' => $this->owner->id,
            'expense_date' => '2026-12-20',
            'amount' => 350000,
            'description' => 'Monthly internet bill',
        ], $attributes));
    }

    public function test_owner_can_access_expense_report(): void
    {
        $this->actingAs($this->owner)
            ->get(route('reports.expenses.index'))
            ->assertOk()
            ->assertSee('Expense Report')
            ->assertSee('Total Expenses')
            ->assertSee('Total Transactions')
            ->assertSee('Average Expense')
            ->assertSee('Category Breakdown')
            ->assertSee('Expense Transactions');
    }

    public function test_admin_can_access_expense_report(): void
    {
        $admin = $this->createUserWithRole(
            'admin',
            $this->store
        );

        $this->actingAs($admin)
            ->get(route('reports.expenses.index'))
            ->assertOk()
            ->assertSee('Expense Report');
    }

    public function test_cashier_cannot_access_expense_report(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('reports.expenses.index'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.expenses.index'))
            ->assertRedirect(route('login'));
    }

    public function test_owner_with_inactive_store_cannot_access_report(): void
    {
        $inactiveStore = Store::factory()->create([
            'is_active' => false,
        ]);

        $owner = $this->createUserWithRole(
            'owner',
            $inactiveStore
        );

        $this->actingAs($owner)
            ->get(route('reports.expenses.index'))
            ->assertForbidden();
    }

    public function test_report_displays_summary_and_expense_records(): void
    {
        $electricity = ExpenseCategory::create([
            'store_id' => $this->store->id,
            'name' => 'Electricity',
            'is_active' => true,
        ]);

        $this->createExpense();

        $this->createExpense([
            'expense_category_id' => $electricity->id,
            'amount' => 250000,
            'description' => 'Monthly electricity bill',
        ]);

        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->assertSee('Rp600.000')
            ->assertSee('Rp300.000')
            ->assertSee('Rp350.000')
            ->assertSee('Rp250.000')
            ->assertSee('Internet')
            ->assertSee('Electricity')
            ->assertSee('Monthly internet bill')
            ->assertSee('Monthly electricity bill')
            ->assertSee('Cash');
    }

    public function test_owner_can_filter_expenses_by_date_range(): void
    {
        $this->createExpense([
            'expense_date' => '2026-11-30',
            'amount' => 100000,
            'description' => 'Before date range',
        ]);

        $this->createExpense([
            'expense_date' => '2026-12-01',
            'amount' => 200000,
            'description' => 'Start date expense',
        ]);

        $this->createExpense([
            'expense_date' => '2026-12-31',
            'amount' => 300000,
            'description' => 'End date expense',
        ]);

        $this->createExpense([
            'expense_date' => '2027-01-01',
            'amount' => 400000,
            'description' => 'After date range',
        ]);

        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->assertSee('Rp500.000')
            ->assertSee('Start date expense')
            ->assertSee('End date expense')
            ->assertDontSee('Before date range')
            ->assertDontSee('After date range');
    }

    public function test_owner_can_filter_expenses_by_category(): void
    {
        $electricity = ExpenseCategory::create([
            'store_id' => $this->store->id,
            'name' => 'Electricity',
            'is_active' => true,
        ]);

        $this->createExpense();

        $this->createExpense([
            'expense_category_id' => $electricity->id,
            'amount' => 250000,
            'description' => 'Electricity bill',
        ]);

        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->set('category', (string) $electricity->id)
            ->assertSee('Rp250.000')
            ->assertSee('Electricity bill')
            ->assertDontSee('Monthly internet bill')
            ->assertDontSee('Rp350.000');
    }

    public function test_owner_can_filter_expenses_by_payment_method(): void
    {
        $transfer = PaymentMethod::create([
            'name' => 'Bank Transfer',
            'code' => 'transfer',
            'is_active' => true,
        ]);

        $this->createExpense();

        $this->createExpense([
            'payment_method_id' => $transfer->id,
            'amount' => 250000,
            'description' => 'Transfer expense',
        ]);

        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->set('paymentMethod', (string) $transfer->id)
            ->assertSee('Rp250.000')
            ->assertSee('Transfer expense')
            ->assertDontSee('Monthly internet bill')
            ->assertDontSee('Rp350.000');
    }

    public function test_report_only_contains_expenses_from_current_store(): void
    {
        $otherStore = Store::factory()->create([
            'is_active' => true,
        ]);

        $otherOwner = $this->createUserWithRole(
            'owner',
            $otherStore
        );

        $otherCategory = ExpenseCategory::create([
            'store_id' => $otherStore->id,
            'name' => 'Other Store Category',
            'is_active' => true,
        ]);

        $this->createExpense();

        $this->createExpense([
            'store_id' => $otherStore->id,
            'expense_category_id' => $otherCategory->id,
            'created_by' => $otherOwner->id,
            'amount' => 900000,
            'description' => 'Other store expense',
        ]);

        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->assertSee('Rp350.000')
            ->assertSee('Monthly internet bill')
            ->assertDontSee('Rp900.000')
            ->assertDontSee('Other store expense')
            ->assertDontSee('Other Store Category');
    }

    public function test_owner_cannot_filter_by_another_stores_category(): void
    {
        $otherStore = Store::factory()->create([
            'is_active' => true,
        ]);

        $otherCategory = ExpenseCategory::create([
            'store_id' => $otherStore->id,
            'name' => 'Other Store Category',
            'is_active' => true,
        ]);

        $this->createExpense();

        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->set('category', (string) $otherCategory->id)
            ->assertSee('Please select a valid category.')
            ->assertSee(
                'Select valid filters to view the expense report.'
            )
            ->assertDontSee('Category Breakdown')
            ->assertDontSee('Monthly internet bill');
    }

    public function test_report_rejects_invalid_payment_method(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->set('paymentMethod', '999999')
            ->assertSee('Please select a valid payment method.')
            ->assertSee(
                'Select valid filters to view the expense report.'
            )
            ->assertDontSee('Category Breakdown');
    }

    public function test_report_rejects_invalid_date_range(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->set('dateFrom', '2026-12-25')
            ->set('dateTo', '2026-12-20')
            ->assertSee(
                'The end date must be on or after the start date.'
            )
            ->assertSee(
                'Select valid filters to view the expense report.'
            )
            ->assertDontSee('Category Breakdown')
            ->assertDontSee('Expense Transactions');
    }

    public function test_report_rejects_missing_date(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->set('dateFrom', '')
            ->assertSee('The start date is required.')
            ->assertSee(
                'Select valid filters to view the expense report.'
            )
            ->assertDontSee('Category Breakdown');
    }

    public function test_owner_can_reset_report_filters(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->set('category', (string) $this->category->id)
            ->set('paymentMethod', (string) $this->paymentMethod->id)
            ->call('resetFilters')
            ->assertSet(
                'dateFrom',
                now()->startOfMonth()->toDateString()
            )
            ->assertSet('dateTo', now()->toDateString())
            ->assertSet('category', '')
            ->assertSet('paymentMethod', '');
    }

    public function test_report_displays_empty_state(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.reports.expenses.index')
            ->assertSee('No category breakdown found.')
            ->assertSee('No expense report data found.')
            ->assertSee('Rp0');
    }
}
