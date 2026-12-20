<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateOwnerUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_owner_can_be_created_successfully(): void
    {
        $ownerRole = Role::create([
            'name' => 'Owner',
            'slug' => 'owner',
        ]);

        $this->artisan('app:create-owner')
            ->expectsQuestion('Owner name', 'NusaPOS Owner')
            ->expectsQuestion('Owner email', 'owner@nusapos.test')
            ->expectsQuestion('Owner password', 'StrongPassword123!')
            ->expectsQuestion('Confirm owner password', 'StrongPassword123!')
            ->expectsOutputToContain('Owner account')
            ->assertExitCode(0);

        $owner = User::where('email', 'owner@nusapos.test')->first();

        $this->assertNotNull($owner);
        $this->assertSame($ownerRole->id, $owner->role_id);
        $this->assertTrue($owner->hasRole('owner'));
        $this->assertTrue(Hash::check('StrongPassword123!', $owner->password));
        $this->assertNull($owner->email_verified_at);
    }

    public function test_second_owner_cannot_be_created(): void
    {
        $ownerRole = Role::create([
            'name' => 'Owner',
            'slug' => 'owner',
        ]);

        User::factory()->create([
            'role_id' => $ownerRole->id,
        ]);

        $this->artisan('app:create-owner')
            ->expectsOutputToContain('An Owner account already exists')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_owner_cannot_be_created_when_owner_role_does_not_exist(): void
    {
        $this->artisan('app:create-owner')
            ->expectsOutputToContain('Owner role was not found')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_owner_cannot_be_created_using_an_existing_email(): void
    {
        $ownerRole = Role::create([
            'name' => 'Owner',
            'slug' => 'owner',
        ]);

        User::factory()->create([
            'email' => 'existing@nusapos.test',
            'role_id' => null,
        ]);

        $this->artisan('app:create-owner')
            ->expectsQuestion('Owner name', 'NusaPOS Owner')
            ->expectsQuestion('Owner email', 'existing@nusapos.test')
            ->expectsQuestion('Owner password', 'StrongPassword123!')
            ->expectsQuestion('Confirm owner password', 'StrongPassword123!')
            ->expectsOutputToContain('has already been taken')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseMissing('users', [
            'email' => 'existing@nusapos.test',
            'role_id' => $ownerRole->id,
        ]);
    }

    public function test_owner_cannot_be_created_when_password_confirmation_does_not_match(): void
    {
        Role::create([
            'name' => 'Owner',
            'slug' => 'owner',
        ]);

        $this->artisan('app:create-owner')
            ->expectsQuestion('Owner name', 'NusaPOS Owner')
            ->expectsQuestion('Owner email', 'owner@nusapos.test')
            ->expectsQuestion('Owner password', 'StrongPassword123!')
            ->expectsQuestion('Confirm owner password', 'DifferentPassword123!')
            ->expectsOutputToContain('confirmation does not match')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }
}
