<?php

namespace Tests\Feature\Expenses;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ExpenseManagementTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $owner;

    private User $admin;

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

        $this->admin = $this->createUserWithRole(
            'admin',
            $this->store
        );

        $this->cashier = $this->createUserWithRole(
            'cashier',
            $this->store
        );

        $this->category = $this->createCategory(
            $this->store,
            'Electricity'
        );

        $this->paymentMethod = PaymentMethod::query()->create([
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);
    }

    private function createUserWithRole(
        string $roleSlug,
        Store $store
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

    private function createCategory(
        Store $store,
        string $name,
        bool $isActive = true
    ): ExpenseCategory {
        return ExpenseCategory::query()->create([
            'store_id' => $store->id,
            'name' => $name,
            'is_active' => $isActive,
        ]);
    }

    private function createExpense(
        Store $store,
        User $user,
        ExpenseCategory $category,
        int $amount,
        string $date,
        string $description
    ): Expense {
        return Expense::query()->create([
            'store_id' => $store->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $this->paymentMethod->id,
            'created_by' => $user->id,
            'expense_date' => $date,
            'amount' => $amount,
            'description' => $description,
        ]);
    }

    private function expenseForm(): \Livewire\Features\SupportTesting\Testable
    {
        return Volt::test('pages.expenses.index')
            ->set('expenseCategoryId', (string) $this->category->id)
            ->set('paymentMethodId', (string) $this->paymentMethod->id)
            ->set('expenseDate', now()->toDateString())
            ->set('amount', '250000')
            ->set('description', 'Monthly electricity payment');
    }

    public function test_owner_can_access_expenses(): void
    {
        $this->actingAs($this->owner)
            ->get(route('expenses.index'))
            ->assertOk();
    }

    public function test_admin_can_access_expenses(): void
    {
        $this->actingAs($this->admin)
            ->get(route('expenses.index'))
            ->assertOk();
    }

    public function test_cashier_cannot_access_expenses(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('expenses.index'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('expenses.index'))
            ->assertRedirect(route('login'));
    }

    public function test_owner_can_create_expense(): void
    {
        Volt::actingAs($this->owner);

        $this->expenseForm()
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('expenses', [
            'store_id' => $this->store->id,
            'expense_category_id' => $this->category->id,
            'payment_method_id' => $this->paymentMethod->id,
            'created_by' => $this->owner->id,
            'amount' => 250000,
            'description' => 'Monthly electricity payment',
        ]);

        $expense = Expense::query()
            ->where('store_id', $this->store->id)
            ->where('created_by', $this->owner->id)
            ->firstOrFail();

        $this->assertSame(
            now()->toDateString(),
            $expense->expense_date->toDateString()
        );
    }

    public function test_admin_can_create_expense(): void
    {
        Volt::actingAs($this->admin);

        $this->expenseForm()
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('expenses', [
            'store_id' => $this->store->id,
            'created_by' => $this->admin->id,
            'amount' => 250000,
        ]);
    }

    public function test_expense_category_is_required(): void
    {
        Volt::actingAs($this->owner);

        $this->expenseForm()
            ->set('expenseCategoryId', '')
            ->call('save')
            ->assertHasErrors(['expenseCategoryId']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_payment_method_is_required(): void
    {
        Volt::actingAs($this->owner);

        $this->expenseForm()
            ->set('paymentMethodId', '')
            ->call('save')
            ->assertHasErrors(['paymentMethodId']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_expense_date_is_required(): void
    {
        Volt::actingAs($this->owner);

        $this->expenseForm()
            ->set('expenseDate', '')
            ->call('save')
            ->assertHasErrors(['expenseDate']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_expense_date_cannot_be_in_the_future(): void
    {
        Volt::actingAs($this->owner);

        $this->expenseForm()
            ->set('expenseDate', now()->addDay()->toDateString())
            ->call('save')
            ->assertHasErrors(['expenseDate']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_expense_amount_must_be_positive(): void
    {
        Volt::actingAs($this->owner);

        $this->expenseForm()
            ->set('amount', '0')
            ->call('save')
            ->assertHasErrors(['amount']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_expense_amount_must_be_an_integer(): void
    {
        Volt::actingAs($this->owner);

        $this->expenseForm()
            ->set('amount', 'abc')
            ->call('save')
            ->assertHasErrors(['amount']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_inactive_category_cannot_be_used(): void
    {
        $category = $this->createCategory(
            $this->store,
            'Inactive Category',
            false
        );

        Volt::actingAs($this->owner);

        $this->expenseForm()
            ->set('expenseCategoryId', (string) $category->id)
            ->call('save')
            ->assertHasErrors(['expenseCategoryId']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_inactive_payment_method_cannot_be_used(): void
    {
        $this->paymentMethod->update([
            'is_active' => false,
        ]);

        Volt::actingAs($this->owner);

        $this->expenseForm()
            ->call('save')
            ->assertHasErrors(['paymentMethodId']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_category_from_another_store_cannot_be_used(): void
    {
        $otherStore = Store::factory()->create();

        $category = $this->createCategory(
            $otherStore,
            'Other Store Category'
        );

        Volt::actingAs($this->owner);

        $this->expenseForm()
            ->set('expenseCategoryId', (string) $category->id)
            ->call('save')
            ->assertHasErrors(['expenseCategoryId']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_expenses_are_scoped_to_current_store(): void
    {
        $otherStore = Store::factory()->create();

        $otherOwner = $this->createUserWithRole(
            'owner',
            $otherStore
        );

        $otherCategory = $this->createCategory(
            $otherStore,
            'Other Store Category'
        );

        $this->createExpense(
            $this->store,
            $this->owner,
            $this->category,
            250000,
            now()->toDateString(),
            'Current Store Expense'
        );

        $this->createExpense(
            $otherStore,
            $otherOwner,
            $otherCategory,
            900000,
            now()->toDateString(),
            'Other Store Expense'
        );

        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.index')
            ->assertSee('Current Store Expense')
            ->assertDontSee('Other Store Expense');
    }

    public function test_expenses_can_be_filtered_by_category(): void
    {
        $internet = $this->createCategory(
            $this->store,
            'Internet'
        );

        $this->createExpense(
            $this->store,
            $this->owner,
            $this->category,
            250000,
            now()->toDateString(),
            'Electricity Payment'
        );

        $this->createExpense(
            $this->store,
            $this->owner,
            $internet,
            350000,
            now()->toDateString(),
            'Internet Payment'
        );

        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.index')
            ->set('filterCategory', (string) $this->category->id)
            ->assertSee('Electricity Payment')
            ->assertDontSee('Internet Payment');
    }

    public function test_expenses_can_be_filtered_by_date(): void
    {
        $this->createExpense(
            $this->store,
            $this->owner,
            $this->category,
            100000,
            '2026-12-19',
            'Before Date Expense'
        );

        $this->createExpense(
            $this->store,
            $this->owner,
            $this->category,
            250000,
            '2026-12-20',
            'Selected Date Expense'
        );

        $this->createExpense(
            $this->store,
            $this->owner,
            $this->category,
            350000,
            '2026-12-21',
            'After Date Expense'
        );

        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.index')
            ->set('dateFrom', '2026-12-20')
            ->set('dateTo', '2026-12-20')
            ->assertSee('Selected Date Expense')
            ->assertDontSee('Before Date Expense')
            ->assertDontSee('After Date Expense');
    }

    public function test_cashier_cannot_create_expense_through_livewire(): void
    {
        Volt::actingAs($this->cashier);

        Volt::test('pages.expenses.index')
            ->assertForbidden();

        $this->assertDatabaseCount('expenses', 0);
    }
}
