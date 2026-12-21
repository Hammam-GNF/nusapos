<?php

namespace Tests\Feature\Catalog;

use App\Models\Role;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class UnitManagementTest extends TestCase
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

    public function test_owner_can_access_unit_management(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)
            ->get(route('catalog.units.index'));

        $response->assertOk();
        $response->assertSee('Unit Management');
    }

    public function test_admin_can_access_unit_management(): void
    {
        $this->createStore();

        $admin = $this->createUserWithRole('admin');

        $response = $this->actingAs($admin)
            ->get(route('catalog.units.index'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_unit_management(): void
    {
        $this->createStore();

        $cashier = $this->createUserWithRole('cashier');

        $response = $this->actingAs($cashier)
            ->get(route('catalog.units.index'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_unit_management(): void
    {
        $response = $this->get(route('catalog.units.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_owner_can_create_unit(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->set('name', 'Pack')
            ->set('abbreviation', 'pack')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('units', [
            'name' => 'Pack',
            'abbreviation' => 'pack',
        ]);
    }

    public function test_unit_name_and_abbreviation_are_trimmed_before_saving(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->set('name', '  Pack  ')
            ->set('abbreviation', '  pack  ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('units', [
            'name' => 'Pack',
            'abbreviation' => 'pack',
        ]);
    }

    public function test_unit_name_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->set('name', '')
            ->set('abbreviation', 'pack')
            ->call('save')
            ->assertHasErrors([
                'name' => 'required',
            ]);

        $this->assertDatabaseCount('units', 0);
    }

    public function test_unit_name_cannot_exceed_50_characters(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->set('name', str_repeat('a', 51))
            ->set('abbreviation', 'pack')
            ->call('save')
            ->assertHasErrors([
                'name' => 'max',
            ]);

        $this->assertDatabaseCount('units', 0);
    }

    public function test_unit_abbreviation_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->set('name', 'Pack')
            ->set('abbreviation', '')
            ->call('save')
            ->assertHasErrors([
                'abbreviation' => 'required',
            ]);

        $this->assertDatabaseCount('units', 0);
    }

    public function test_unit_abbreviation_cannot_exceed_20_characters(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->set('name', 'Pack')
            ->set('abbreviation', str_repeat('a', 21))
            ->call('save')
            ->assertHasErrors([
                'abbreviation' => 'max',
            ]);

        $this->assertDatabaseCount('units', 0);
    }

    public function test_unit_abbreviation_must_be_unique(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Unit::create([
            'name' => 'Pieces',
            'abbreviation' => 'pcs',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->set('name', 'Another Unit')
            ->set('abbreviation', 'pcs')
            ->call('save')
            ->assertHasErrors([
                'abbreviation' => 'unique',
            ]);

        $this->assertDatabaseCount('units', 1);
    }

    public function test_unit_can_be_updated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $unit = Unit::create([
            'name' => 'Pack',
            'abbreviation' => 'pack',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->call('edit', $unit->id)
            ->set('name', 'Package')
            ->set('abbreviation', 'pkg')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'name' => 'Package',
            'abbreviation' => 'pkg',
        ]);
    }

    public function test_unit_can_keep_its_own_abbreviation_when_updated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $unit = Unit::create([
            'name' => 'Pieces',
            'abbreviation' => 'pcs',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->call('edit', $unit->id)
            ->set('name', 'Individual Pieces')
            ->set('abbreviation', 'pcs')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'name' => 'Individual Pieces',
            'abbreviation' => 'pcs',
        ]);
    }

    public function test_unit_cannot_use_another_units_abbreviation(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Unit::create([
            'name' => 'Pieces',
            'abbreviation' => 'pcs',
        ]);

        $anotherUnit = Unit::create([
            'name' => 'Box',
            'abbreviation' => 'box',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->call('edit', $anotherUnit->id)
            ->set('abbreviation', 'pcs')
            ->call('save')
            ->assertHasErrors([
                'abbreviation' => 'unique',
            ]);

        $this->assertDatabaseHas('units', [
            'id' => $anotherUnit->id,
            'abbreviation' => 'box',
        ]);
    }

    public function test_unit_search_filters_by_name(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Unit::create([
            'name' => 'Kilogram',
            'abbreviation' => 'kg',
        ]);

        Unit::create([
            'name' => 'Liter',
            'abbreviation' => 'l',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->set('search', 'Kilogram')
            ->assertSee('Kilogram')
            ->assertDontSee('Liter');
    }

    public function test_unit_search_filters_by_abbreviation(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Unit::create([
            'name' => 'Kilogram',
            'abbreviation' => 'kg',
        ]);

        Unit::create([
            'name' => 'Liter',
            'abbreviation' => 'l',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.units.index')
            ->set('search', 'kg')
            ->assertSee('Kilogram')
            ->assertDontSee('Liter');
    }
}
