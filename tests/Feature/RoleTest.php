<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_have_a_role(): void
    {
        $role = Role::create([
            'name' => 'Owner',
            'slug' => 'owner',
        ]);

        $user = User::factory()->create([
            'role_id' => $role->id,
        ]);

        $this->assertInstanceOf(Role::class, $user->role);
        $this->assertEquals('owner', $user->role->slug);
    }

    public function test_user_can_be_checked_against_a_role(): void
    {
        $role = Role::create([
            'name' => 'Admin',
            'slug' => 'admin',
        ]);

        $user = User::factory()->create([
            'role_id' => $role->id,
        ]);

        $this->assertTrue($user->hasRole('admin'));
        $this->assertFalse($user->hasRole('owner'));
    }

    public function test_user_with_unrecognized_role_does_not_have_known_roles(): void
    {
        $role = Role::create([
            'name' => 'Staff',
            'slug' => 'staff',
        ]);

        $user = User::factory()->create([
            'role_id' => $role->id,
        ]);

        $this->assertFalse($user->hasRole('owner'));
        $this->assertFalse($user->hasRole('admin'));
        $this->assertFalse($user->hasRole('cashier'));
    }

    public function test_role_can_have_multiple_users(): void
    {
        $role = Role::create([
            'name' => 'Cashier',
            'slug' => 'cashier',
        ]);

        User::factory()->count(2)->create([
            'role_id' => $role->id,
        ]);

        $this->assertCount(2, $role->users);
    }
}
