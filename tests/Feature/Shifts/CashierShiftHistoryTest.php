<?php

namespace Tests\Feature\Shifts;

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\Shifts\CashierShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierShiftHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $owner;

    private User $cashier;

    private CashierShiftService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::query()->create([
            'name' => 'Test Store',
            'code' => 'TEST-STORE',
            'is_active' => true,
        ]);

        $this->owner = $this->createUser(
            $this->store,
            'owner'
        );

        $this->cashier = $this->createUser(
            $this->store,
            'cashier'
        );

        $this->service = app(CashierShiftService::class);
    }

    private function createUser(
        Store $store,
        string $roleSlug,
        array $attributes = []
    ): User {
        $role = Role::query()->firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => ucfirst($roleSlug)]
        );

        return User::factory()->create(array_merge([
            'role_id' => $role->id,
            'store_id' => $store->id,
            'email_verified_at' => now(),
        ], $attributes));
    }

    private function createOtherStore(): Store
    {
        return Store::query()->create([
            'name' => 'Other Store',
            'code' => 'OTHER-STORE',
            'is_active' => true,
        ]);
    }

    public function test_owner_can_access_shift_history_index(): void
    {
        $this->service->open(
            $this->cashier,
            100000
        );

        $this->actingAs($this->owner)
            ->get(route('pos.shifts.history.index'))
            ->assertOk();
    }

    public function test_owner_can_access_shift_history_detail(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        $this->service->close(
            $this->cashier,
            $shift->id,
            100000
        );

        $this->actingAs($this->owner)
            ->get(route('pos.shifts.history.show', [
                'cashierShift' => $shift->id,
            ]))
            ->assertOk();
    }

    public function test_cashier_cannot_access_shift_history_index(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('pos.shifts.history.index'))
            ->assertForbidden();
    }

    public function test_cashier_cannot_access_shift_history_detail(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        $this->actingAs($this->cashier)
            ->get(route('pos.shifts.history.show', [
                'cashierShift' => $shift->id,
            ]))
            ->assertForbidden();
    }

    public function test_admin_cannot_access_shift_history_index(): void
    {
        $admin = $this->createUser(
            $this->store,
            'admin'
        );

        $this->actingAs($admin)
            ->get(route('pos.shifts.history.index'))
            ->assertForbidden();
    }

    public function test_admin_cannot_access_shift_history_detail(): void
    {
        $admin = $this->createUser(
            $this->store,
            'admin'
        );

        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        $this->actingAs($admin)
            ->get(route('pos.shifts.history.show', [
                'cashierShift' => $shift->id,
            ]))
            ->assertForbidden();
    }

    public function test_owner_cannot_view_another_stores_shift_detail(): void
    {
        $otherStore = $this->createOtherStore();

        $otherCashier = $this->createUser(
            $otherStore,
            'cashier'
        );

        $otherShift = $this->service->open(
            $otherCashier,
            200000
        );

        $this->actingAs($this->owner)
            ->get(route('pos.shifts.history.show', [
                'cashierShift' => $otherShift->id,
            ]))
            ->assertNotFound();
    }

    public function test_owner_only_sees_shifts_from_own_store(): void
    {
        $this->cashier->update([
            'name' => 'Cashier Current Store',
        ]);

        $this->service->open(
            $this->cashier,
            100000
        );

        $otherStore = $this->createOtherStore();

        $otherCashier = $this->createUser(
            $otherStore,
            'cashier',
            ['name' => 'Cashier Other Store']
        );

        $this->service->open(
            $otherCashier,
            200000
        );

        $this->actingAs($this->owner)
            ->get(route('pos.shifts.history.index'))
            ->assertOk()
            ->assertSee('Cashier Current Store')
            ->assertDontSee('Cashier Other Store');
    }
}
