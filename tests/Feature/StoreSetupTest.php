<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class StoreSetupTest extends TestCase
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
            'email_verified_at' => null,
        ]);
    }

    public function test_owner_can_access_store_setup_without_verified_email(): void
    {
        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)->get(route('store.setup'));

        $response->assertOk();
        $response->assertSee('Set Up Your Store');
    }

    public function test_guest_cannot_access_store_setup(): void
    {
        $response = $this->get(route('store.setup'));

        $response->assertRedirect(route('login'));
    }

    public function test_admin_cannot_access_store_setup(): void
    {
        $admin = $this->createUserWithRole('admin');

        $response = $this->actingAs($admin)->get(route('store.setup'));

        $response->assertForbidden();
    }

    public function test_cashier_cannot_access_store_setup(): void
    {
        $cashier = $this->createUserWithRole('cashier');

        $response = $this->actingAs($cashier)->get(route('store.setup'));

        $response->assertForbidden();
    }

    public function test_owner_can_create_initial_store(): void
    {
        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.store.setup')
            ->set('name', 'Toko Sejahtera')
            ->set('code', 'toko-001')
            ->set('address', 'Jl. Merdeka No. 10')
            ->set('phone', '081234567890')
            ->set('email', 'toko@example.com')
            ->set('timezone', 'Asia/Jakarta')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('stores', [
            'name' => 'Toko Sejahtera',
            'code' => 'TOKO-001',
            'address' => 'Jl. Merdeka No. 10',
            'phone' => '081234567890',
            'email' => 'toko@example.com',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $store = Store::where('code', 'TOKO-001')->firstOrFail();

        $this->assertDatabaseHas('users', [
            'id' => $owner->id,
            'store_id' => $store->id,
        ]);

        $this->assertDatabaseCount('stores', 1);
    }

    public function test_store_setup_requires_name_and_code(): void
    {
        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.store.setup')
            ->set('name', '')
            ->set('code', '')
            ->call('save')
            ->assertHasErrors([
                'name' => 'required',
                'code' => 'required',
            ]);

        $this->assertDatabaseCount('stores', 0);
    }

    public function test_store_code_must_be_alpha_dash(): void
    {
        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.store.setup')
            ->set('name', 'Toko Sejahtera')
            ->set('code', 'TOKO 001')
            ->call('save')
            ->assertHasErrors([
                'code' => 'alpha_dash',
            ]);

        $this->assertDatabaseCount('stores', 0);
    }

    public function test_store_email_must_be_valid(): void
    {
        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.store.setup')
            ->set('name', 'Toko Sejahtera')
            ->set('code', 'TOKO-001')
            ->set('email', 'invalid-email')
            ->call('save')
            ->assertHasErrors([
                'email' => 'email',
            ]);

        $this->assertDatabaseCount('stores', 0);
    }

    public function test_store_code_must_be_unique(): void
    {
        $owner = $this->createUserWithRole('owner');

        Store::create([
            'name' => 'Toko Pertama',
            'code' => 'TOKO-001',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.store.setup')
            ->set('name', 'Toko Kedua')
            ->set('code', 'TOKO-001')
            ->call('save')
            ->assertHasErrors([
                'code' => 'unique',
            ]);

        $this->assertDatabaseCount('stores', 1);
    }

    public function test_owner_cannot_create_second_store(): void
    {
        $owner = $this->createUserWithRole('owner');

        Store::create([
            'name' => 'Toko Pertama',
            'code' => 'TOKO-001',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.store.setup')
            ->set('name', 'Toko Kedua')
            ->set('code', 'TOKO-002')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseCount('stores', 1);

        $this->assertDatabaseMissing('stores', [
            'code' => 'TOKO-002',
        ]);
    }

    public function test_store_setup_uses_default_timezone(): void
    {
        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.store.setup')
            ->set('name', 'Toko Sejahtera')
            ->set('code', 'TOKO-001')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('stores', [
            'code' => 'TOKO-001',
            'timezone' => 'Asia/Jakarta',
        ]);
    }
}
