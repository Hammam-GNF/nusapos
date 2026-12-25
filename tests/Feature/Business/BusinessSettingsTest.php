<?php

namespace Tests\Feature\Business;

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Tests\TestCase;

class BusinessSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role): User
    {
        $roleModel = Role::create([
            'name' => ucfirst($role),
            'slug' => $role,
        ]);

        $store = Store::create([
            'name' => 'Toko Testing',
            'code' => 'TOKO-'.Str::upper((string) Str::ulid()),
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        return User::factory()->create([
            'role_id' => $roleModel->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);
    }

    public function test_owner_can_access_business_settings(): void
    {
        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner)
            ->get(route('business.settings'))
            ->assertOk()
            ->assertSee('Business Settings')
            ->assertSee($owner->store->name)
            ->assertSee($owner->store->code);
    }

    public function test_admin_cannot_access_business_settings(): void
    {
        $admin = $this->createUserWithRole('admin');

        $this->actingAs($admin)
            ->get(route('business.settings'))
            ->assertForbidden();
    }

    public function test_cashier_cannot_access_business_settings(): void
    {
        $cashier = $this->createUserWithRole('cashier');

        $this->actingAs($cashier)
            ->get(route('business.settings'))
            ->assertForbidden();
    }

    public function test_owner_can_update_business_settings(): void
    {
        $owner = $this->createUserWithRole('owner');
        $store = $owner->store;
        $originalCode = $store->code;

        Volt::actingAs($owner)
            ->test('pages.business.settings')
            ->set('name', 'Toko Nusantara')
            ->set('address', 'Jl. Merdeka No. 10')
            ->set('phone', '081234567890')
            ->set('email', 'toko@example.com')
            ->set('timezone', 'Asia/Makassar')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Business settings updated successfully.');

        $this->assertDatabaseHas('stores', [
            'id' => $store->id,
            'name' => 'Toko Nusantara',
            'code' => $originalCode,
            'address' => 'Jl. Merdeka No. 10',
            'phone' => '081234567890',
            'email' => 'toko@example.com',
            'timezone' => 'Asia/Makassar',
        ]);
    }

    public function test_business_settings_requires_store_name(): void
    {
        $owner = $this->createUserWithRole('owner');

        Volt::actingAs($owner)
            ->test('pages.business.settings')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors(['name' => 'required']);

        $this->assertDatabaseHas('stores', [
            'id' => $owner->store->id,
            'name' => 'Toko Testing',
        ]);
    }

    public function test_business_settings_rejects_invalid_email(): void
    {
        $owner = $this->createUserWithRole('owner');

        Volt::actingAs($owner)
            ->test('pages.business.settings')
            ->set('email', 'invalid-email')
            ->call('save')
            ->assertHasErrors(['email' => 'email']);

        $this->assertDatabaseHas('stores', [
            'id' => $owner->store->id,
            'email' => null,
        ]);
    }

    public function test_business_settings_rejects_invalid_timezone(): void
    {
        $owner = $this->createUserWithRole('owner');

        Volt::actingAs($owner)
            ->test('pages.business.settings')
            ->set('timezone', 'Europe/London')
            ->call('save')
            ->assertHasErrors(['timezone' => 'in']);

        $this->assertDatabaseHas('stores', [
            'id' => $owner->store->id,
            'timezone' => 'Asia/Jakarta',
        ]);
    }

    public function test_optional_store_fields_can_be_cleared(): void
    {
        $owner = $this->createUserWithRole('owner');

        $owner->store->update([
            'address' => 'Alamat Lama',
            'phone' => '081234567890',
            'email' => 'lama@example.com',
        ]);

        Volt::actingAs($owner)
            ->test('pages.business.settings')
            ->set('address', '')
            ->set('phone', '')
            ->set('email', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('stores', [
            'id' => $owner->store->id,
            'address' => null,
            'phone' => null,
            'email' => null,
        ]);
    }
}
