<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(
        string $role,
        bool $withStore = true,
    ): User {
        $roleModel = Role::create([
            'name' => ucfirst($role),
            'slug' => $role,
        ]);

        $store = $withStore
            ? Store::create([
                'name' => 'Toko Testing',
                'code' => 'TOKO-'.Str::upper((string) Str::ulid()),
            ])
            : null;

        return User::factory()->create([
            'role_id' => $roleModel->id,
            'store_id' => $store?->id,
        ]);
    }

    public function test_owner_can_access_owner_abilities(): void
    {
        $owner = $this->createUserWithRole('owner');

        $this->assertTrue(Gate::forUser($owner)->allows('access-dashboard'));
        $this->assertTrue(Gate::forUser($owner)->allows('manage-users'));
        $this->assertTrue(Gate::forUser($owner)->allows('manage-business-settings'));
        $this->assertTrue(Gate::forUser($owner)->allows('manage-catalog'));
        $this->assertTrue(Gate::forUser($owner)->allows('manage-procurement'));
        $this->assertTrue(Gate::forUser($owner)->allows('manage-inventory'));
        $this->assertTrue(Gate::forUser($owner)->allows('view-inventory'));
        $this->assertTrue(Gate::forUser($owner)->allows('access-pos'));
        $this->assertTrue(Gate::forUser($owner)->allows('view-reports'));
        $this->assertTrue(Gate::forUser($owner)->allows('manage-customers'));
    }

    public function test_admin_can_access_authorized_abilities(): void
    {
        $admin = $this->createUserWithRole('admin');

        $this->assertTrue(Gate::forUser($admin)->allows('access-dashboard'));
        $this->assertFalse(Gate::forUser($admin)->allows('manage-users'));
        $this->assertFalse(Gate::forUser($admin)->allows('manage-business-settings'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-catalog'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-procurement'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-inventory'));
        $this->assertTrue(Gate::forUser($admin)->allows('view-inventory'));
        $this->assertTrue(Gate::forUser($admin)->allows('access-pos'));
        $this->assertFalse(Gate::forUser($admin)->allows('view-reports'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-customers'));
    }

    public function test_owner_without_store_cannot_manage_procurement(): void
    {
        $owner = $this->createUserWithRole('owner', withStore: false);

        $this->assertFalse(
            Gate::forUser($owner)->allows('manage-procurement')
        );

        $this->assertFalse(
            Gate::forUser($owner)->allows('access-pos')
        );
    }

    public function test_admin_without_store_cannot_manage_procurement(): void
    {
        $admin = $this->createUserWithRole('admin', withStore: false);

        $this->assertFalse(
            Gate::forUser($admin)->allows('manage-procurement')
        );

        $this->assertFalse(
            Gate::forUser($admin)->allows('access-pos')
        );
    }

    public function test_owner_without_store_cannot_manage_inventory(): void
    {
        $owner = $this->createUserWithRole('owner', withStore: false);

        $this->assertFalse(Gate::forUser($owner)->allows('manage-inventory'));
        $this->assertFalse(Gate::forUser($owner)->allows('view-inventory'));
    }

    public function test_admin_without_store_cannot_manage_inventory(): void
    {
        $admin = $this->createUserWithRole('admin', withStore: false);

        $this->assertFalse(Gate::forUser($admin)->allows('manage-inventory'));
        $this->assertFalse(Gate::forUser($admin)->allows('view-inventory'));
    }

    public function test_cashier_without_store_cannot_view_inventory(): void
    {
        $cashier = $this->createUserWithRole('cashier', withStore: false);

        $this->assertFalse(Gate::forUser($cashier)->allows('view-inventory'));

        $this->assertFalse(
            Gate::forUser($cashier)->allows('access-pos')
        );
    }

    public function test_cashier_can_only_access_cashier_abilities(): void
    {
        $cashier = $this->createUserWithRole('cashier');

        $this->assertTrue(Gate::forUser($cashier)->allows('access-dashboard'));
        $this->assertFalse(Gate::forUser($cashier)->allows('manage-users'));
        $this->assertFalse(Gate::forUser($cashier)->allows('manage-business-settings'));
        $this->assertFalse(Gate::forUser($cashier)->allows('manage-catalog'));
        $this->assertFalse(Gate::forUser($cashier)->allows('manage-procurement'));
        $this->assertFalse(Gate::forUser($cashier)->allows('manage-inventory'));
        $this->assertTrue(Gate::forUser($cashier)->allows('view-inventory'));
        $this->assertTrue(Gate::forUser($cashier)->allows('access-pos'));
        $this->assertFalse(Gate::forUser($cashier)->allows('view-reports'));
        $this->assertFalse(Gate::forUser($cashier)->allows('manage-customers'));
    }

    public function test_user_with_unrecognized_role_cannot_access_authorized_abilities(): void
    {
        $user = $this->createUserWithRole('staff');

        $this->assertFalse(Gate::forUser($user)->allows('access-dashboard'));
        $this->assertFalse(Gate::forUser($user)->allows('manage-users'));
        $this->assertFalse(Gate::forUser($user)->allows('manage-business-settings'));
        $this->assertFalse(Gate::forUser($user)->allows('manage-catalog'));
        $this->assertFalse(Gate::forUser($user)->allows('manage-procurement'));
        $this->assertFalse(Gate::forUser($user)->allows('manage-inventory'));
        $this->assertFalse(Gate::forUser($user)->allows('view-inventory'));
        $this->assertFalse(Gate::forUser($user)->allows('access-pos'));
        $this->assertFalse(Gate::forUser($user)->allows('view-reports'));
        $this->assertFalse(Gate::forUser($user)->allows('manage-customers'));
    }

    public function test_user_with_unrecognized_role_cannot_access_dashboard(): void
    {
        $user = $this->createUserWithRole('staff');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertForbidden();
    }

    public function test_user_can_access_own_profile(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/profile');

        $response->assertOk();
    }

    public function test_users_cannot_access_inventory_when_store_is_inactive(): void
    {
        $owner = $this->createUserWithRole('owner');
        $admin = $this->createUserWithRole('admin');
        $cashier = $this->createUserWithRole('cashier');

        Store::query()->update([
            'is_active' => false,
        ]);

        foreach ([$owner, $admin, $cashier] as $user) {
            $this->assertFalse(
                Gate::forUser($user)->allows('view-inventory')
            );

            $this->assertFalse(
                Gate::forUser($user)->allows('access-pos')
            );
        }

        $this->assertFalse(
            Gate::forUser($owner)->allows('manage-inventory')
        );

        $this->assertFalse(
            Gate::forUser($admin)->allows('manage-inventory')
        );
    }
}
