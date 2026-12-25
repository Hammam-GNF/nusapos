<?php

namespace Tests\Feature\Users;

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createRole(string $slug): Role
    {
        return Role::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
        ]);
    }

    private function createStore(bool $isActive = true): Store
    {
        return Store::create([
            'name' => 'Toko Testing',
            'code' => 'TOKO-TEST',
            'is_active' => $isActive,
        ]);
    }

    private function createOwner(): User
    {
        $role = $this->createRole('owner');

        return User::factory()->create([
            'role_id' => $role->id,
            'store_id' => null,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
    }

    public function test_owner_can_create_admin(): void
    {
        $store = $this->createStore();
        $owner = $this->createOwner();
        $role = $this->createRole('admin');

        $this->actingAs($owner);

        Volt::test('pages.users.index')
            ->set('name', 'Admin Testing')
            ->set('email', 'admin@example.com')
            ->set('roleId', (string) $role->id)
            ->set('storeId', (string) $store->id)
            ->set('password', 'Password123!')
            ->set('password_confirmation', 'Password123!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('userId', null)
            ->assertSet('name', '')
            ->assertSet('email', '');

        $this->assertDatabaseHas('users', [
            'name' => 'Admin Testing',
            'email' => 'admin@example.com',
            'role_id' => $role->id,
            'store_id' => $store->id,
            'is_active' => true,
            'email_verified_at' => null,
        ]);

        $admin = User::where('email', 'admin@example.com')
            ->firstOrFail();

        $this->assertTrue(
            Hash::check('Password123!', $admin->password)
        );
    }

    public function test_owner_can_create_cashier(): void
    {
        $store = $this->createStore();
        $owner = $this->createOwner();
        $role = $this->createRole('cashier');

        $this->actingAs($owner);

        Volt::test('pages.users.index')
            ->set('name', 'Kasir Testing')
            ->set('email', 'kasir@example.com')
            ->set('roleId', (string) $role->id)
            ->set('storeId', (string) $store->id)
            ->set('password', 'Password123!')
            ->set('password_confirmation', 'Password123!')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'name' => 'Kasir Testing',
            'email' => 'kasir@example.com',
            'role_id' => $role->id,
            'store_id' => $store->id,
            'is_active' => true,
            'email_verified_at' => null,
        ]);
    }

    public function test_user_name_can_be_trimmed(): void
    {
        $store = $this->createStore();
        $owner = $this->createOwner();
        $role = $this->createRole('admin');

        $this->actingAs($owner);

        Volt::test('pages.users.index')
            ->set('name', '  Admin Testing  ')
            ->set('email', 'admin@example.com')
            ->set('roleId', (string) $role->id)
            ->set('storeId', (string) $store->id)
            ->set('password', 'Password123!')
            ->set('password_confirmation', 'Password123!')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'name' => 'Admin Testing',
            'email' => 'admin@example.com',
        ]);
    }

    public function test_user_can_be_updated(): void
    {
        $store = $this->createStore();
        $owner = $this->createOwner();
        $adminRole = $this->createRole('admin');
        $cashierRole = $this->createRole('cashier');

        $user = User::factory()->create([
            'name' => 'Admin Lama',
            'email' => 'user@example.com',
            'role_id' => $adminRole->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.users.index')
            ->call('edit', $user->id)
            ->assertSet('userId', $user->id)
            ->set('name', 'Kasir Baru')
            ->set('roleId', (string) $cashierRole->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('userId', null);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Kasir Baru',
            'role_id' => $cashierRole->id,
            'store_id' => $store->id,
        ]);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $store = $this->createStore();
        $owner = $this->createOwner();
        $role = $this->createRole('admin');

        User::factory()->create([
            'email' => 'existing@example.com',
            'role_id' => $role->id,
            'store_id' => $store->id,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.users.index')
            ->set('name', 'Admin Baru')
            ->set('email', 'existing@example.com')
            ->set('roleId', (string) $role->id)
            ->set('storeId', (string) $store->id)
            ->set('password', 'Password123!')
            ->set('password_confirmation', 'Password123!')
            ->call('save')
            ->assertHasErrors([
                'email' => 'unique',
            ]);

        $this->assertDatabaseCount('users', 2);
    }

    public function test_inactive_store_cannot_be_assigned(): void
    {
        $store = $this->createStore(false);
        $owner = $this->createOwner();
        $role = $this->createRole('admin');

        $this->actingAs($owner);

        Volt::test('pages.users.index')
            ->set('name', 'Admin Testing')
            ->set('email', 'admin@example.com')
            ->set('roleId', (string) $role->id)
            ->set('storeId', (string) $store->id)
            ->set('password', 'Password123!')
            ->set('password_confirmation', 'Password123!')
            ->call('save')
            ->assertHasErrors([
                'storeId' => 'exists',
            ]);

        $this->assertDatabaseMissing('users', [
            'email' => 'admin@example.com',
        ]);
    }

    public function test_user_can_be_deactivated(): void
    {
        $store = $this->createStore();
        $owner = $this->createOwner();
        $role = $this->createRole('cashier');

        $user = User::factory()->create([
            'role_id' => $role->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.users.index')
            ->call('confirmStatusChange', $user->id)
            ->assertSet('statusUserId', $user->id)
            ->assertSet('targetStatus', false)
            ->call('updateStatus')
            ->assertHasNoErrors()
            ->assertSet('statusUserId', null);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'is_active' => false,
        ]);
    }

    public function test_user_can_be_reactivated(): void
    {
        $store = $this->createStore();
        $owner = $this->createOwner();
        $role = $this->createRole('cashier');

        $user = User::factory()->create([
            'role_id' => $role->id,
            'store_id' => $store->id,
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.users.index')
            ->call('confirmStatusChange', $user->id)
            ->assertSet('targetStatus', true)
            ->call('updateStatus')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'is_active' => true,
        ]);
    }

    public function test_deactivating_user_being_edited_resets_form(): void
    {
        $store = $this->createStore();
        $owner = $this->createOwner();
        $role = $this->createRole('admin');

        $user = User::factory()->create([
            'name' => 'Admin Testing',
            'role_id' => $role->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.users.index')
            ->call('edit', $user->id)
            ->assertSet('userId', $user->id)
            ->call('confirmStatusChange', $user->id)
            ->call('updateStatus')
            ->assertHasNoErrors()
            ->assertSet('userId', null)
            ->assertSet('name', '')
            ->assertSet('email', '')
            ->assertSet('roleId', '')
            ->assertSet('storeId', '');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'is_active' => false,
        ]);
    }

    public function test_changing_email_resets_verification_date(): void
    {
        $store = $this->createStore();
        $owner = $this->createOwner();
        $role = $this->createRole('admin');

        $user = User::factory()->create([
            'email' => 'old@example.com',
            'email_verified_at' => now(),
            'role_id' => $role->id,
            'store_id' => $store->id,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.users.index')
            ->call('edit', $user->id)
            ->set('email', 'new@example.com')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'new@example.com',
            'email_verified_at' => null,
        ]);
    }

    public function test_owner_can_access_user_management(): void
    {
        $this->createStore();
        $owner = $this->createOwner();

        $this->actingAs($owner)
            ->get(route('users.index'))
            ->assertOk();
    }

    public function test_admin_cannot_access_user_management(): void
    {
        $store = $this->createStore();
        $role = $this->createRole('admin');

        $admin = User::factory()->create([
            'role_id' => $role->id,
            'store_id' => $store->id,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_cashier_cannot_access_user_management(): void
    {
        $store = $this->createStore();
        $role = $this->createRole('cashier');

        $cashier = User::factory()->create([
            'role_id' => $role->id,
            'store_id' => $store->id,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($cashier)
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_guest_cannot_access_user_management(): void
    {
        $this->get(route('users.index'))
            ->assertRedirect(route('login'));
    }
}
