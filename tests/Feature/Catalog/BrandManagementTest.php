<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class BrandManagementTest extends TestCase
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

    public function test_owner_can_access_brand_management(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)
            ->get(route('catalog.brands.index'));

        $response->assertOk();
        $response->assertSee('Brand Management');
    }

    public function test_admin_can_access_brand_management(): void
    {
        $this->createStore();

        $admin = $this->createUserWithRole('admin');

        $response = $this->actingAs($admin)
            ->get(route('catalog.brands.index'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_brand_management(): void
    {
        $this->createStore();

        $cashier = $this->createUserWithRole('cashier');

        $response = $this->actingAs($cashier)
            ->get(route('catalog.brands.index'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_brand_management(): void
    {
        $response = $this->get(route('catalog.brands.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_owner_can_create_brand(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.brands.index')
            ->set('name', 'Samsung')
            ->set('description', 'Electronic products')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('brands', [
            'name' => 'Samsung',
            'description' => 'Electronic products',
            'is_active' => true,
        ]);
    }

    public function test_brand_name_is_trimmed_before_saving(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.brands.index')
            ->set('name', '  Samsung  ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('brands', [
            'name' => 'Samsung',
        ]);
    }

    public function test_brand_name_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.brands.index')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors([
                'name' => 'required',
            ]);

        $this->assertDatabaseCount('brands', 0);
    }

    public function test_brand_name_cannot_exceed_100_characters(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.brands.index')
            ->set('name', str_repeat('a', 101))
            ->call('save')
            ->assertHasErrors([
                'name' => 'max',
            ]);

        $this->assertDatabaseCount('brands', 0);
    }

    public function test_brand_with_duplicate_name_can_be_created(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Brand::factory()->create([
            'name' => 'Samsung',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.brands.index')
            ->set('name', 'Samsung')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('brands', 2);
    }

    public function test_brand_can_be_updated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $brand = Brand::factory()->create([
            'name' => 'Samsung',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.brands.index')
            ->call('edit', $brand->id)
            ->set('name', 'Samsung Electronics')
            ->set('description', 'Consumer electronics')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('brands', [
            'id' => $brand->id,
            'name' => 'Samsung Electronics',
            'description' => 'Consumer electronics',
        ]);
    }

    public function test_brand_can_be_deactivated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $brand = Brand::factory()->create([
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.brands.index')
            ->call('toggleStatus', $brand->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('brands', [
            'id' => $brand->id,
            'is_active' => false,
        ]);
    }

    public function test_brand_can_be_activated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $brand = Brand::factory()->create([
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.brands.index')
            ->call('toggleStatus', $brand->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('brands', [
            'id' => $brand->id,
            'is_active' => true,
        ]);
    }

    public function test_brand_description_can_be_empty(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.brands.index')
            ->set('name', 'Unbranded')
            ->set('description', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('brands', [
            'name' => 'Unbranded',
            'description' => null,
        ]);
    }

    public function test_brand_search_filters_results(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Brand::factory()->create([
            'name' => 'Samsung',
        ]);

        Brand::factory()->create([
            'name' => 'Unilever',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.brands.index')
            ->set('search', 'Samsung')
            ->assertSee('Samsung')
            ->assertDontSee('Unilever');
    }
}
