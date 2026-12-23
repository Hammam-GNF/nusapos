<?php

namespace Tests\Feature\PaymentMethods;

use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PaymentMethodManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role): User
    {
        $store = Store::query()->firstOrFail();

        $roleModel = Role::create([
            'name' => ucfirst($role),
            'slug' => $role,
        ]);

        return User::factory()->create([
            'role_id' => $roleModel->id,
            'store_id' => $store->id,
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

    public function test_owner_can_access_payment_method_management(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)
            ->get(route('payment-methods.index'));

        $response->assertOk();
        $response->assertSee('Payment Method Management');
    }

    public function test_admin_can_access_payment_method_management(): void
    {
        $this->createStore();

        $admin = $this->createUserWithRole('admin');

        $response = $this->actingAs($admin)
            ->get(route('payment-methods.index'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_payment_method_management(): void
    {
        $this->createStore();

        $cashier = $this->createUserWithRole('cashier');

        $response = $this->actingAs($cashier)
            ->get(route('payment-methods.index'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_payment_method_management(): void
    {
        $response = $this->get(route('payment-methods.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_owner_can_create_payment_method(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.payment-methods.index')
            ->set('name', 'Bank Transfer')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('payment_methods', [
            'name' => 'Bank Transfer',
            'code' => 'bank-transfer',
            'is_active' => true,
        ]);
    }

    public function test_payment_method_name_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.payment-methods.index')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors([
                'name' => 'required',
            ]);

        $this->assertDatabaseCount('payment_methods', 0);
    }

    public function test_payment_method_name_cannot_exceed_100_characters(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.payment-methods.index')
            ->set('name', str_repeat('a', 101))
            ->call('save')
            ->assertHasErrors([
                'name' => 'max',
            ]);

        $this->assertDatabaseCount('payment_methods', 0);
    }

    public function test_payment_method_code_must_be_unique(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        PaymentMethod::create([
            'name' => 'Bank Transfer',
            'code' => 'bank-transfer',
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.payment-methods.index')
            ->set('name', 'Bank Transfer')
            ->call('save')
            ->assertHasErrors([
                'name',
            ]);

        $this->assertDatabaseCount('payment_methods', 1);
    }

    public function test_payment_method_can_be_renamed_without_changing_its_code(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $paymentMethod = PaymentMethod::create([
            'name' => 'Bank Transfer',
            'code' => 'bank-transfer',
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.payment-methods.index')
            ->call('edit', $paymentMethod->id)
            ->set('name', 'Manual Bank Transfer')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('payment_methods', [
            'id' => $paymentMethod->id,
            'name' => 'Manual Bank Transfer',
            'code' => 'bank-transfer',
            'is_active' => true,
        ]);
    }

    public function test_owner_can_deactivate_payment_method(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $paymentMethod = PaymentMethod::create([
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);

        PaymentMethod::create([
            'name' => 'QRIS',
            'code' => 'qris',
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.payment-methods.index')
            ->call('toggleStatus', $paymentMethod->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('payment_methods', [
            'id' => $paymentMethod->id,
            'is_active' => 0,
        ]);
    }

    public function test_owner_can_activate_payment_method(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $paymentMethod = PaymentMethod::create([
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.payment-methods.index')
            ->call('toggleStatus', $paymentMethod->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('payment_methods', [
            'id' => $paymentMethod->id,
            'is_active' => 1,
        ]);
    }

    public function test_last_active_payment_method_cannot_be_deactivated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $paymentMethod = PaymentMethod::create([
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.payment-methods.index')
            ->call('toggleStatus', $paymentMethod->id)
            ->assertHasNoErrors()
            ->assertSee('Minimal satu metode pembayaran harus tetap aktif.');

        $this->assertDatabaseHas('payment_methods', [
            'id' => $paymentMethod->id,
            'is_active' => 1,
        ]);
    }

    public function test_cashier_cannot_create_payment_method_through_livewire(): void
    {
        $this->createStore();

        $cashier = $this->createUserWithRole('cashier');

        $this->actingAs($cashier);

        Volt::test('pages.payment-methods.index')
            ->set('name', 'Unauthorized Method')
            ->call('save')
            ->assertForbidden();

        $this->assertDatabaseCount('payment_methods', 0);
    }

    public function test_payment_method_code_cannot_exceed_50_characters(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.payment-methods.index')
            ->set('name', str_repeat('a', 51))
            ->call('save')
            ->assertHasErrors([
                'name',
            ]);

        $this->assertDatabaseCount('payment_methods', 0);
    }
}
