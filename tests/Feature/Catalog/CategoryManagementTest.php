<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role): User
    {
        $roleModel = Role::create([
            'name' => ucfirst($role),
            'slug' => $role,
        ]);

        return User::factory()->create([
            'role_id' => $roleModel->id,
            'email_verified_at' => now(),
        ]);
    }

    private function createStore(): void
    {
        Store::create([
            'name' => 'Toko Testing',
            'code' => 'TOKO-TEST',
        ]);
    }

    public function test_owner_can_access_category_management(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)
            ->get(route('catalog.categories.index'));

        $response->assertOk();
        $response->assertSee('Category Management');
    }

    public function test_admin_can_access_category_management(): void
    {
        $this->createStore();

        $admin = $this->createUserWithRole('admin');

        $response = $this->actingAs($admin)
            ->get(route('catalog.categories.index'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_category_management(): void
    {
        $this->createStore();

        $cashier = $this->createUserWithRole('cashier');

        $response = $this->actingAs($cashier)
            ->get(route('catalog.categories.index'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_category_management(): void
    {
        $response = $this->get(route('catalog.categories.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_owner_can_create_category(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->set('name', 'Food and Beverages')
            ->set('description', 'Food products')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Food and Beverages',
            'slug' => 'food-and-beverages',
            'description' => 'Food products',
            'is_active' => true,
        ]);
    }

    public function test_category_slug_is_generated_automatically(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->set('name', '  Household Products  ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Household Products',
            'slug' => 'household-products',
        ]);
    }

    public function test_duplicate_category_names_generate_unique_slugs(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Category::factory()->create([
            'name' => 'Beverages',
            'slug' => 'beverages',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->set('name', 'Beverages')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Beverages',
            'slug' => 'beverages-2',
        ]);
    }

    public function test_category_name_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors([
                'name' => 'required',
            ]);

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_category_name_cannot_exceed_100_characters(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->set('name', str_repeat('a', 101))
            ->call('save')
            ->assertHasErrors([
                'name' => 'max',
            ]);

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_category_can_be_updated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $category = Category::factory()->create([
            'name' => 'Food',
            'slug' => 'food',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->call('edit', $category->id)
            ->set('name', 'Fresh Food')
            ->set('description', 'Fresh food products')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Fresh Food',
            'slug' => 'fresh-food',
            'description' => 'Fresh food products',
        ]);
    }

    public function test_category_can_be_deactivated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $category = Category::factory()->create([
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->call('toggleStatus', $category->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'is_active' => false,
        ]);
    }

    public function test_category_can_be_activated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $category = Category::factory()->create([
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->call('toggleStatus', $category->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'is_active' => true,
        ]);
    }

    public function test_category_description_can_be_empty(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->set('name', 'Accessories')
            ->set('description', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Accessories',
            'description' => null,
        ]);
    }

    public function test_category_search_filters_results(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Category::factory()->create([
            'name' => 'Beverages',
            'slug' => 'beverages',
        ]);

        Category::factory()->create([
            'name' => 'Electronics',
            'slug' => 'electronics',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->set('search', 'Beverages')
            ->assertSee('Beverages')
            ->assertDontSee('Electronics');
    }

    public function test_category_with_special_character_only_is_rejected(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.categories.index')
            ->set('name', '!!!')
            ->call('save')
            ->assertHasErrors([
                'name',
            ]);

        $this->assertDatabaseCount('categories', 0);
    }
}
