<?php

namespace Tests\Feature\Procurement;

use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SupplierManagementTest extends TestCase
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
            'store_id' => Store::query()->value('id'),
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

    public function test_owner_can_access_supplier_management(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)
            ->get(route('procurement.suppliers.index'));

        $response->assertOk();
        $response->assertSee('Supplier Management');
    }

    public function test_admin_can_access_supplier_management(): void
    {
        $this->createStore();

        $admin = $this->createUserWithRole('admin');

        $response = $this->actingAs($admin)
            ->get(route('procurement.suppliers.index'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_supplier_management(): void
    {
        $this->createStore();

        $cashier = $this->createUserWithRole('cashier');

        $response = $this->actingAs($cashier)
            ->get(route('procurement.suppliers.index'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_supplier_management(): void
    {
        $response = $this->get(route('procurement.suppliers.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_owner_can_create_supplier(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.procurement.suppliers.index')
            ->set('name', 'PT Sumber Makmur')
            ->set('contact_person', 'Budi Santoso')
            ->set('phone', '081234567890')
            ->set('email', 'supplier@example.com')
            ->set('address', 'Purwokerto')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('suppliers', [
            'name' => 'PT Sumber Makmur',
            'contact_person' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'supplier@example.com',
            'address' => 'Purwokerto',
            'is_active' => true,
        ]);
    }

    public function test_supplier_optional_fields_can_be_empty(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.procurement.suppliers.index')
            ->set('name', 'Supplier Tanpa Kontak')
            ->set('contact_person', '')
            ->set('phone', '')
            ->set('email', '')
            ->set('address', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('suppliers', [
            'name' => 'Supplier Tanpa Kontak',
            'contact_person' => null,
            'phone' => null,
            'email' => null,
            'address' => null,
        ]);
    }

    public function test_supplier_name_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.procurement.suppliers.index')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors(['name' => 'required']);

        $this->assertDatabaseCount('suppliers', 0);
    }

    public function test_supplier_email_must_be_valid(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.procurement.suppliers.index')
            ->set('name', 'Supplier Testing')
            ->set('email', 'invalid-email')
            ->call('save')
            ->assertHasErrors(['email' => 'email']);

        $this->assertDatabaseCount('suppliers', 0);
    }

    public function test_owner_can_edit_supplier(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $supplier = Supplier::create([
            'name' => 'Supplier Lama',
            'phone' => '081111111111',
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.suppliers.index')
            ->call('edit', $supplier->id)
            ->assertSet('supplierId', $supplier->id)
            ->assertSet('name', 'Supplier Lama')
            ->set('name', 'Supplier Baru')
            ->set('phone', '082222222222')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'name' => 'Supplier Baru',
            'phone' => '082222222222',
        ]);

        $this->assertDatabaseCount('suppliers', 1);
    }

    public function test_owner_can_deactivate_supplier(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $supplier = Supplier::create([
            'name' => 'Supplier Testing',
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.suppliers.index')
            ->call('toggleStatus', $supplier->id);

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'is_active' => false,
        ]);
    }

    public function test_owner_can_activate_supplier(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $supplier = Supplier::create([
            'name' => 'Supplier Testing',
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.procurement.suppliers.index')
            ->call('toggleStatus', $supplier->id);

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'is_active' => true,
        ]);
    }

    public function test_cashier_cannot_create_supplier_through_livewire_action(): void
    {
        $this->createStore();

        $cashier = $this->createUserWithRole('cashier');

        $this->actingAs($cashier);

        Volt::test('pages.procurement.suppliers.index')
            ->set('name', 'Supplier Tidak Sah')
            ->call('save')
            ->assertForbidden();

        $this->assertDatabaseMissing('suppliers', [
            'name' => 'Supplier Tidak Sah',
        ]);
    }

    public function test_supplier_search_matches_name_and_contact_information(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Supplier::create([
            'name' => 'PT Sumber Makmur',
            'contact_person' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'sumber@example.com',
            'is_active' => true,
        ]);

        Supplier::create([
            'name' => 'PT Maju Jaya',
            'contact_person' => 'Andi Wijaya',
            'phone' => '082222222222',
            'email' => 'maju@example.com',
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        $component = Volt::test('pages.procurement.suppliers.index');

        $component
            ->set('search', 'Sumber Makmur')
            ->assertSee('PT Sumber Makmur')
            ->assertDontSee('maju@example.com');

        $component
            ->set('search', 'Andi Wijaya')
            ->assertSee('PT Maju Jaya')
            ->assertDontSee('sumber@example.com');
    }

    public function test_owner_without_store_cannot_access_supplier_management(): void
    {
        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)
            ->get(route('procurement.suppliers.index'));

        $response->assertForbidden();
    }

    public function test_owner_with_inactive_store_cannot_access_supplier_management(): void
    {
        $store = Store::create([
            'name' => 'Toko Nonaktif',
            'code' => 'TOKO-NONAKTIF',
            'is_active' => false,
        ]);

        $owner = $this->createUserWithRole('owner');

        $owner->update([
            'store_id' => $store->id,
        ]);

        $response = $this->actingAs($owner)
            ->get(route('procurement.suppliers.index'));

        $response->assertForbidden();
    }
}
