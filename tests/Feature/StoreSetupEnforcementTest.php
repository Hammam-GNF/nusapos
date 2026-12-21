<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StoreSetupEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(
        string $role,
        bool $verified = true,
        ?int $storeId = null,
    ): User {
        $roleModel = Role::create([
            'name' => ucfirst($role),
            'slug' => $role,
        ]);

        return User::factory()->create([
            'role_id' => $roleModel->id,
            'store_id' => $storeId,
            'email_verified_at' => $verified ? now() : null,
        ]);
    }

    public function test_owner_without_store_is_redirected_to_store_setup(): void
    {
        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)
            ->get(route('dashboard'));

        $response->assertRedirect(route('store.setup'));
    }

    public function test_unverified_owner_without_store_can_access_store_setup(): void
    {
        $owner = $this->createUserWithRole('owner', verified: false);

        $response = $this->actingAs($owner)
            ->get(route('store.setup'));

        $response->assertOk();
        $response->assertSee('Set Up Your Store');
    }

    public function test_owner_with_store_is_redirected_from_store_setup_to_dashboard(): void
    {
        $store = Store::create([
            'name' => 'Toko Sejahtera',
            'code' => 'TOKO-001',
        ]);

        $owner = $this->createUserWithRole(
            'owner',
            verified: true,
            storeId: $store->id,
        );

        $response = $this->actingAs($owner)
            ->get(route('store.setup'));

        $response->assertRedirect(route('dashboard'));
    }

    public function test_verified_owner_with_store_can_access_dashboard(): void
    {
        $store = Store::create([
            'name' => 'Toko Sejahtera',
            'code' => 'TOKO-001',
        ]);

        $owner = $this->createUserWithRole(
            'owner',
            verified: true,
            storeId: $store->id,
        );

        $this->assertSame($store->id, $owner->fresh()->store_id);

        $response = $this->actingAs($owner)
            ->get(route('dashboard'));

        $response->assertOk();
    }

    public function test_unverified_owner_with_store_is_redirected_to_email_verification(): void
    {
        $store = Store::create([
            'name' => 'Toko Sejahtera',
            'code' => 'TOKO-001',
        ]);

        $owner = $this->createUserWithRole(
            'owner',
            verified: false,
            storeId: $store->id,
        );

        $response = $this->actingAs($owner)
            ->get(route('dashboard'));

        $response->assertRedirect(route('verification.notice'));
    }

    public function test_admin_can_access_dashboard_without_owner_onboarding(): void
    {
        $store = Store::create([
            'name' => 'Toko Sejahtera',
            'code' => 'TOKO-001',
        ]);

        $admin = $this->createUserWithRole(
            'admin',
            verified: true,
            storeId: $store->id,
        );

        $response = $this->actingAs($admin)
            ->get(route('dashboard'));

        $response->assertOk();
    }

    public function test_cashier_can_access_dashboard_without_owner_onboarding(): void
    {
        $store = Store::create([
            'name' => 'Toko Sejahtera',
            'code' => 'TOKO-001',
        ]);

        $cashier = $this->createUserWithRole(
            'cashier',
            verified: true,
            storeId: $store->id,
        );

        $response = $this->actingAs($cashier)
            ->get(route('dashboard'));

        $response->assertOk();
    }

    public function test_admin_cannot_access_store_setup(): void
    {
        $admin = $this->createUserWithRole('admin');

        $response = $this->actingAs($admin)
            ->get(route('store.setup'));

        $response->assertForbidden();
    }

    public function test_cashier_cannot_access_store_setup(): void
    {
        $cashier = $this->createUserWithRole('cashier');

        $response = $this->actingAs($cashier)
            ->get(route('store.setup'));

        $response->assertForbidden();
    }

    public function test_owner_without_store_is_redirected_to_setup_even_when_another_store_exists(): void
    {
        Store::create([
            'name' => 'Toko Existing',
            'code' => 'TOKO-EXISTING',
        ]);

        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)
            ->get(route('dashboard'));

        $response->assertRedirect(route('store.setup'));
    }

    public function test_owner_can_be_assigned_to_existing_store_during_setup(): void
    {
        $store = Store::create([
            'name' => 'Toko Existing',
            'code' => 'TOKO-EXISTING',
        ]);

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner)
            ->get(route('store.setup'))
            ->assertOk();

        Livewire::actingAs($owner)
            ->test('pages.store.setup')
            ->set('name', 'Toko Baru')
            ->set('code', 'TOKO-BARU')
            ->set('timezone', 'Asia/Jakarta')
            ->call('save')
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseCount('stores', 1);

        $this->assertDatabaseHas('users', [
            'id' => $owner->id,
            'store_id' => $store->id,
        ]);
    }
}
