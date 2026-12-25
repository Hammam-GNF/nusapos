<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_can_have_multiple_users(): void
    {
        $store = Store::create([
            'name' => 'Toko Utama',
            'code' => 'TOKO-001',
        ]);

        User::factory()->count(2)->create([
            'store_id' => $store->id,
        ]);

        $this->assertCount(2, $store->users);
    }

    public function test_user_can_belong_to_a_store(): void
    {
        $store = Store::create([
            'name' => 'Toko Utama',
            'code' => 'TOKO-001',
        ]);

        $user = User::factory()->create([
            'store_id' => $store->id,
        ]);

        $this->assertInstanceOf(Store::class, $user->store);
        $this->assertEquals($store->id, $user->store->id);
    }

    public function test_user_can_exist_without_a_store(): void
    {
        $user = User::factory()->create([
            'store_id' => null,
        ]);

        $this->assertNull($user->store_id);
        $this->assertNull($user->store);
    }

    public function test_user_store_id_can_be_assigned_through_mass_assignment(): void
    {
        $store = Store::create([
            'name' => 'Toko Utama',
            'code' => 'TOKO-001',
        ]);

        $user = User::factory()->create([
            'store_id' => $store->id,
        ]);

        $this->assertEquals($store->id, $user->store_id);
    }

    public function test_user_cannot_reference_a_nonexistent_store(): void
    {
        $this->expectException(QueryException::class);

        User::factory()->create([
            'store_id' => 999999,
        ]);
    }

    public function test_store_has_default_timezone_and_active_status(): void
    {
        $store = Store::create([
            'name' => 'Toko Utama',
            'code' => 'TOKO-001',
        ]);

        $store->refresh();

        $this->assertEquals('Asia/Jakarta', $store->timezone);
        $this->assertTrue($store->is_active);
    }

    public function test_user_must_have_a_role(): void
    {
        $this->expectException(QueryException::class);

        User::factory()->create([
            'role_id' => null,
        ]);
    }

    public function test_store_code_must_be_unique(): void
    {
        Store::create([
            'name' => 'Toko Pertama',
            'code' => 'TOKO-001',
        ]);

        $this->expectException(QueryException::class);

        Store::create([
            'name' => 'Toko Kedua',
            'code' => 'TOKO-001',
        ]);
    }
}
