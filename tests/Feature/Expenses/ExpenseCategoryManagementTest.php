<?php

namespace Tests\Feature\Expenses;

use App\Models\ExpenseCategory;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ExpenseCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $owner;

    private User $admin;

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

        $this->admin = $this->createUserWithRole(
            'admin',
            $this->store
        );

        $this->cashier = $this->createUserWithRole(
            'cashier',
            $this->store
        );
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
            'description' => null,
            'is_active' => $isActive,
        ]);
    }

    public function test_owner_can_access_expense_categories(): void
    {
        $this->actingAs($this->owner)
            ->get(route('expenses.categories.index'))
            ->assertOk()
            ->assertSee('Expense Category Management');
    }

    public function test_admin_can_access_expense_categories(): void
    {
        $this->actingAs($this->admin)
            ->get(route('expenses.categories.index'))
            ->assertOk();
    }

    public function test_cashier_cannot_access_expense_categories(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('expenses.categories.index'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('expenses.categories.index'))
            ->assertRedirect(route('login'));
    }

    public function test_owner_can_create_expense_category(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.categories.index')
            ->set('name', 'Electricity')
            ->set('description', 'Monthly electricity bill')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('expense_categories', [
            'store_id' => $this->store->id,
            'name' => 'Electricity',
            'description' => 'Monthly electricity bill',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_create_expense_category(): void
    {
        Volt::actingAs($this->admin);

        Volt::test('pages.expenses.categories.index')
            ->set('name', 'Internet')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('expense_categories', [
            'store_id' => $this->store->id,
            'name' => 'Internet',
        ]);
    }

    public function test_category_name_is_required(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.categories.index')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors([
                'name' => 'required',
            ]);

        $this->assertDatabaseCount('expense_categories', 0);
    }

    public function test_category_name_cannot_exceed_100_characters(): void
    {
        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.categories.index')
            ->set('name', str_repeat('a', 101))
            ->call('save')
            ->assertHasErrors([
                'name' => 'max',
            ]);

        $this->assertDatabaseCount('expense_categories', 0);
    }

    public function test_category_name_must_be_unique_per_store(): void
    {
        $this->createCategory($this->store, 'Electricity');

        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.categories.index')
            ->set('name', 'Electricity')
            ->call('save')
            ->assertHasErrors([
                'name' => 'unique',
            ]);

        $this->assertDatabaseCount('expense_categories', 1);
    }

    public function test_category_name_can_be_used_by_another_store(): void
    {
        $otherStore = Store::factory()->create();

        $this->createCategory($otherStore, 'Electricity');

        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.categories.index')
            ->set('name', 'Electricity')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('expense_categories', [
            'store_id' => $this->store->id,
            'name' => 'Electricity',
        ]);

        $this->assertDatabaseCount('expense_categories', 2);
    }

    public function test_owner_can_update_category(): void
    {
        $category = $this->createCategory(
            $this->store,
            'Electricity'
        );

        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.categories.index')
            ->call('edit', $category->id)
            ->set('name', 'Electricity Bill')
            ->set('description', 'Updated description')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('expense_categories', [
            'id' => $category->id,
            'store_id' => $this->store->id,
            'name' => 'Electricity Bill',
            'description' => 'Updated description',
        ]);
    }

    public function test_category_can_be_updated_without_changing_name(): void
    {
        $category = $this->createCategory(
            $this->store,
            'Electricity'
        );

        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.categories.index')
            ->call('edit', $category->id)
            ->set('description', 'Updated description')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('expense_categories', [
            'id' => $category->id,
            'name' => 'Electricity',
            'description' => 'Updated description',
        ]);
    }

    public function test_owner_can_deactivate_and_activate_category(): void
    {
        $category = $this->createCategory(
            $this->store,
            'Electricity'
        );

        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.categories.index')
            ->call('toggleStatus', $category->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('expense_categories', [
            'id' => $category->id,
            'is_active' => false,
        ]);

        Volt::test('pages.expenses.categories.index')
            ->call('toggleStatus', $category->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('expense_categories', [
            'id' => $category->id,
            'is_active' => true,
        ]);
    }

    public function test_category_list_is_scoped_to_current_store(): void
    {
        $otherStore = Store::factory()->create();

        $this->createCategory($this->store, 'Current Store Category');

        $this->createCategory($otherStore, 'Other Store Category');

        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.categories.index')
            ->assertSee('Current Store Category')
            ->assertDontSee('Other Store Category');
    }

    public function test_category_search_filters_results(): void
    {
        $this->createCategory($this->store, 'Electricity');
        $this->createCategory($this->store, 'Internet');

        Volt::actingAs($this->owner);

        Volt::test('pages.expenses.categories.index')
            ->set('search', 'Electricity')
            ->assertSee('Electricity')
            ->assertDontSee('Internet');
    }

    public function test_cashier_cannot_create_category_through_livewire(): void
    {
        Volt::actingAs($this->cashier);

        Volt::test('pages.expenses.categories.index')
            ->assertForbidden();

        $this->assertDatabaseCount('expense_categories', 0);
    }

    public function test_category_cannot_be_deactivated_by_another_store(): void
    {
        $otherStore = Store::factory()->create();

        $category = $this->createCategory(
            $otherStore,
            'Other Store Category'
        );

        Volt::actingAs($this->owner);

        try {
            Volt::test('pages.expenses.categories.index')
                ->call('toggleStatus', $category->id);

            $this->fail(
                'Expected the category from another store to be inaccessible.'
            );
        } catch (ModelNotFoundException $exception) {
            $this->assertSame(
                ExpenseCategory::class,
                $exception->getModel()
            );
        }

        $this->assertDatabaseHas('expense_categories', [
            'id' => $category->id,
            'store_id' => $otherStore->id,
            'is_active' => true,
        ]);
    }
}
