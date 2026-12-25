<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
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

    public function test_owner_can_access_customer_management(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)
            ->get(route('customers.index'));

        $response->assertOk();
        $response->assertSee('Customer Management');
    }

    public function test_admin_can_access_customer_management(): void
    {
        $this->createStore();

        $admin = $this->createUserWithRole('admin');

        $response = $this->actingAs($admin)
            ->get(route('customers.index'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_customer_management(): void
    {
        $this->createStore();

        $cashier = $this->createUserWithRole('cashier');

        $response = $this->actingAs($cashier)
            ->get(route('customers.index'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_customer_management(): void
    {
        $response = $this->get(route('customers.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_owner_can_create_customer(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->set('name', 'Budi Santoso')
            ->set('phone', '081234567890')
            ->set('email', 'budi@example.com')
            ->set('address', 'Purwokerto')
            ->set('notes', 'Regular customer')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customers', [
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi@example.com',
            'address' => 'Purwokerto',
            'notes' => 'Regular customer',
        ]);
    }

    public function test_customer_name_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors([
                'name' => 'required',
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_customer_name_cannot_exceed_255_characters(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->set('name', str_repeat('a', 256))
            ->call('save')
            ->assertHasErrors([
                'name' => 'max',
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_customer_email_must_be_valid(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->set('name', 'Budi Santoso')
            ->set('email', 'invalid-email')
            ->call('save')
            ->assertHasErrors([
                'email' => 'email',
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_customer_optional_fields_can_be_empty(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->set('name', 'Budi Santoso')
            ->set('phone', '')
            ->set('email', '')
            ->set('address', '')
            ->set('notes', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customers', [
            'name' => 'Budi Santoso',
            'phone' => null,
            'email' => null,
            'address' => null,
            'notes' => null,
        ]);
    }

    public function test_customer_can_be_updated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $customer = Customer::factory()->create([
            'name' => 'Budi',
            'phone' => '081111111111',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->call('edit', $customer->id)
            ->set('name', 'Budi Santoso')
            ->set('phone', '082222222222')
            ->set('email', 'budi@example.com')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'Budi Santoso',
            'phone' => '082222222222',
            'email' => 'budi@example.com',
        ]);

        $this->assertDatabaseCount('customers', 1);
    }

    public function test_customer_can_be_deleted(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $customer = Customer::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->call('confirmDeleteRequest', $customer->id)
            ->call('deleteCustomer')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('customers', [
            'id' => $customer->id,
        ]);
    }

    public function test_deleting_customer_preserves_sales_history(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $store = Store::firstOrFail();

        $customer = Customer::factory()->create();

        $sale = Sale::create([
            'store_id' => $store->id,
            'user_id' => $owner->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-CUSTOMER-DELETE-001',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->call('confirmDeleteRequest', $customer->id)
            ->call('deleteCustomer')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('customers', [
            'id' => $customer->id,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'invoice_number' => 'INV-CUSTOMER-DELETE-001',
            'customer_id' => null,
        ]);
    }

    public function test_customer_search_filters_by_name(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Customer::factory()->create([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi.santoso@example.com',
        ]);

        Customer::factory()->create([
            'name' => 'Siti Aminah',
            'phone' => '089876543210',
            'email' => 'siti.aminah@example.com',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->set('search', 'Budi')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Aminah');
    }

    public function test_customer_search_filters_by_phone(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Customer::factory()->create([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
        ]);

        Customer::factory()->create([
            'name' => 'Siti Aminah',
            'phone' => '089876543210',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->set('search', '081234567890')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Aminah');
    }

    public function test_customer_search_filters_by_email(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Customer::factory()->create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
        ]);

        Customer::factory()->create([
            'name' => 'Siti Aminah',
            'email' => 'siti@example.com',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.customers.index')
            ->set('search', 'budi@example.com')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Aminah');
    }

    public function test_cashier_cannot_create_customer_through_customer_management(): void
    {
        $this->createStore();

        $cashier = $this->createUserWithRole('cashier');

        $this->actingAs($cashier);

        Volt::test('pages.customers.index')
            ->set('name', 'Unauthorized Customer')
            ->call('save')
            ->assertForbidden();

        $this->assertDatabaseCount('customers', 0);
    }
}
