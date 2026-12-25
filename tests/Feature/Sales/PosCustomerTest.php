<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\Sales\SaleCartService;
use App\Services\Shifts\CashierShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PosCustomerTest extends TestCase
{
    use RefreshDatabase;

    private function createStore(): Store
    {
        return Store::query()->create([
            'name' => 'Toko Testing',
            'code' => 'TOKO-TEST',
            'is_active' => true,
        ]);
    }

    private function createUserWithRole(
        Store $store,
        string $role
    ): User {
        $roleModel = Role::query()->create([
            'name' => ucfirst($role),
            'slug' => $role,
        ]);

        return User::factory()->create([
            'role_id' => $roleModel->id,
            'store_id' => $store->id,
            'email_verified_at' => now(),
        ]);
    }

    private function createDraft(User $user): Sale
    {
        return app(SaleCartService::class)
            ->getOrCreateDraft($user);
    }

    private function openCashierShift(User $user): void
    {
        app(CashierShiftService::class)->open(
            $user,
            100000
        );
    }

    public function test_owner_can_access_pos_customer_features(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole($store, 'owner');

        $this->openCashierShift($owner);

        $this->actingAs($owner);

        Volt::test('pages.sales.pos')
            ->assertSee('Customer')
            ->assertSee('Search Customer')
            ->assertSee('Add New Customer');
    }

    public function test_admin_can_access_pos_customer_creation(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole($store, 'admin');

        $this->openCashierShift($admin);

        $this->actingAs($admin);

        Volt::test('pages.sales.pos')
            ->assertSee('Add New Customer');
    }

    public function test_cashier_can_access_customer_selection_but_cannot_create_customer(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole($store, 'cashier');

        $this->openCashierShift($cashier);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->assertSee('Customer')
            ->assertSee('Search Customer')
            ->assertDontSee('Add New Customer');
    }

    public function test_cashier_can_search_customer_by_name(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole($store, 'cashier');

        Customer::factory()->create([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi@example.com',
        ]);

        Customer::factory()->create([
            'name' => 'Siti Aminah',
            'phone' => '089876543210',
            'email' => 'siti@example.com',
        ]);

        $this->openCashierShift($cashier);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('customerSearch', 'Budi')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Aminah');
    }

    public function test_cashier_can_search_customer_by_phone(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole($store, 'cashier');

        Customer::factory()->create([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
        ]);

        Customer::factory()->create([
            'name' => 'Siti Aminah',
            'phone' => '089876543210',
        ]);

        $this->openCashierShift($cashier);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('customerSearch', '081234567890')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Aminah');
    }

    public function test_cashier_can_search_customer_by_email(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole($store, 'cashier');

        Customer::factory()->create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
        ]);

        Customer::factory()->create([
            'name' => 'Siti Aminah',
            'email' => 'siti@example.com',
        ]);

        $this->openCashierShift($cashier);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('customerSearch', 'budi@example.com')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Aminah');
    }

    public function test_cashier_can_select_customer_for_own_draft(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole($store, 'cashier');

        $sale = $this->createDraft($cashier);

        $customer = Customer::factory()->create([
            'name' => 'Budi Santoso',
        ]);

        $this->openCashierShift($cashier);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->call('selectCustomer', $customer->id)
            ->assertHasNoErrors()
            ->assertSee('Budi Santoso');

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => $customer->id,
        ]);
    }

    public function test_cashier_can_remove_customer_from_own_draft(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole($store, 'cashier');

        $customer = Customer::factory()->create([
            'name' => 'Budi Santoso',
        ]);

        $sale = $this->createDraft($cashier);

        $sale->update([
            'customer_id' => $customer->id,
        ]);

        $this->openCashierShift($cashier);

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->call('removeCustomer')
            ->assertHasNoErrors()
            ->assertSee('No customer selected.');

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => null,
        ]);
    }

    public function test_cashier_cannot_create_customer_through_pos(): void
    {
        $store = $this->createStore();
        $cashier = $this->createUserWithRole($store, 'cashier');

        $this->actingAs($cashier);

        Volt::test('pages.sales.pos')
            ->set('newCustomerName', 'Unauthorized Customer')
            ->set('newCustomerPhone', '081234567890')
            ->call('createCustomer')
            ->assertForbidden();

        $this->assertDatabaseMissing('customers', [
            'name' => 'Unauthorized Customer',
        ]);
    }

    public function test_owner_can_create_customer_and_automatically_select_it(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole($store, 'owner');

        $sale = $this->createDraft($owner);

        $this->openCashierShift($owner);

        $this->actingAs($owner);

        Volt::test('pages.sales.pos')
            ->set('newCustomerName', 'Budi Santoso')
            ->set('newCustomerPhone', '081234567890')
            ->set('newCustomerEmail', 'budi@example.com')
            ->call('createCustomer')
            ->assertHasNoErrors()
            ->assertSee('Budi Santoso')
            ->assertSee('Customer berhasil ditambahkan dan dipilih untuk transaksi.');

        $customer = Customer::query()
            ->where('name', 'Budi Santoso')
            ->firstOrFail();

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi@example.com',
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => $customer->id,
        ]);
    }

    public function test_admin_can_create_customer_from_pos(): void
    {
        $store = $this->createStore();
        $admin = $this->createUserWithRole($store, 'admin');

        $sale = $this->createDraft($admin);

        $this->openCashierShift($admin);

        $this->actingAs($admin);

        Volt::test('pages.sales.pos')
            ->set('newCustomerName', 'Siti Aminah')
            ->call('createCustomer')
            ->assertHasNoErrors()
            ->assertSee('Siti Aminah');

        $customer = Customer::query()
            ->where('name', 'Siti Aminah')
            ->firstOrFail();

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => $customer->id,
        ]);
    }

    public function test_customer_creation_requires_name(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole($store, 'owner');

        $this->actingAs($owner);

        Volt::test('pages.sales.pos')
            ->set('newCustomerName', '')
            ->call('createCustomer')
            ->assertHasErrors([
                'newCustomerName' => 'required',
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_customer_creation_rejects_invalid_email(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole($store, 'owner');

        $this->actingAs($owner);

        Volt::test('pages.sales.pos')
            ->set('newCustomerName', 'Budi Santoso')
            ->set('newCustomerEmail', 'invalid-email')
            ->call('createCustomer')
            ->assertHasErrors([
                'newCustomerEmail' => 'email',
            ]);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_customer_creation_accepts_empty_optional_fields(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole($store, 'owner');

        $this->openCashierShift($owner);

        $this->actingAs($owner);

        Volt::test('pages.sales.pos')
            ->set('newCustomerName', 'Budi Santoso')
            ->set('newCustomerPhone', '')
            ->set('newCustomerEmail', '')
            ->call('createCustomer')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customers', [
            'name' => 'Budi Santoso',
            'phone' => null,
            'email' => null,
        ]);
    }

    public function test_customer_creation_is_rolled_back_when_assignment_fails(): void
    {
        $store = $this->createStore();
        $owner = $this->createUserWithRole($store, 'owner');

        $sale = $this->createDraft($owner);

        $cartService = \Mockery::mock(SaleCartService::class);

        $cartService->shouldReceive('getOrCreateDraft')
            ->once()
            ->with($owner)
            ->andReturn($sale);

        $cartService->shouldReceive('setCustomer')
            ->once()
            ->withArgs(function (
                User $user,
                int $saleId,
                ?int $customerId
            ) use ($owner, $sale): bool {
                return $user->is($owner)
                    && $saleId === $sale->id
                    && $customerId !== null;
            })
            ->andThrow(
                ValidationException::withMessages([
                    'customer' => 'Gagal mengaitkan customer ke transaksi.',
                ])
            );

        app()->instance(SaleCartService::class, $cartService);

        $this->actingAs($owner);

        Volt::test('pages.sales.pos')
            ->set('newCustomerName', 'Rollback Customer')
            ->call('createCustomer')
            ->assertHasErrors(['customer']);

        $this->assertDatabaseMissing('customers', [
            'name' => 'Rollback Customer',
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'customer_id' => null,
        ]);
    }
}
