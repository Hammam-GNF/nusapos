<?php

namespace Tests\Feature\Reports;

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class InventoryReportTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::factory()->create();
    }

    private function createUser(string $role, ?Store $store = null): User
    {
        $roleModel = Role::firstOrCreate(
            ['slug' => $role],
            ['name' => ucfirst($role)]
        );

        return User::factory()->create([
            'role_id' => $roleModel->id,
            'store_id' => ($store ?? $this->store)->id,
            'email_verified_at' => now(),
        ]);
    }

    public function test_owner_can_access_inventory_report(): void
    {
        $owner = $this->createUser('owner');

        $this->actingAs($owner)
            ->get(route('reports.inventory.index'))
            ->assertOk()
            ->assertSee('Inventory Report')
            ->assertSee('Inventory Breakdown')
            ->assertSee('Inventory Value');
    }

    public function test_admin_can_access_inventory_report(): void
    {
        $admin = $this->createUser('admin');

        $this->actingAs($admin)
            ->get(route('reports.inventory.index'))
            ->assertOk()
            ->assertSee('Inventory Report')
            ->assertSee('Inventory Breakdown')
            ->assertSee('Inventory Value');
    }

    public function test_cashier_cannot_access_inventory_report(): void
    {
        $cashier = $this->createUser('cashier');

        $this->actingAs($cashier)
            ->get(route('reports.inventory.index'))
            ->assertForbidden();
    }

    public function test_owner_cannot_access_report_when_store_is_inactive(): void
    {
        $owner = $this->createUser('owner');

        $this->store->update([
            'is_active' => false,
        ]);

        $this->actingAs($owner)
            ->get(route('reports.inventory.index'))
            ->assertForbidden();
    }

    public function test_owner_can_filter_inventory_and_reset_filters(): void
    {
        $owner = $this->createUser('owner');

        $low = Product::factory()->create([
            'name' => 'Low Stock Coffee',
        ]);

        $healthy = Product::factory()->create([
            'name' => 'Healthy Stock Tea',
        ]);

        InventoryStock::create([
            'store_id' => $this->store->id,
            'product_id' => $low->id,
            'quantity' => 3,
            'average_cost' => 10000,
        ]);

        InventoryStock::create([
            'store_id' => $this->store->id,
            'product_id' => $healthy->id,
            'quantity' => 20,
            'average_cost' => 5000,
        ]);

        Volt::actingAs($owner)
            ->test('pages.reports.inventory.index')
            ->assertSee('Low Stock Coffee')
            ->assertSee('Healthy Stock Tea')
            ->set('status', 'low_stock')
            ->assertSee('Low Stock Coffee')
            ->assertDontSee('Healthy Stock Tea')
            ->set('search', 'Coffee')
            ->assertSee('Low Stock Coffee')
            ->call('resetFilters')
            ->assertSet('search', '')
            ->assertSet('category', '')
            ->assertSet('status', '')
            ->assertSet('threshold', '5')
            ->assertSee('Healthy Stock Tea');
    }

    public function test_invalid_threshold_does_not_display_report_data(): void
    {
        $owner = $this->createUser('owner');

        Volt::actingAs($owner)
            ->test('pages.reports.inventory.index')
            ->set('threshold', '-1')
            ->assertSee('Select valid filters to view the inventory report.')
            ->assertDontSee('Inventory Breakdown')
            ->call('resetFilters')
            ->assertSet('threshold', '5')
            ->assertSee('Inventory Breakdown');
    }

    public function test_invalid_status_is_rejected(): void
    {
        $owner = $this->createUser('owner');

        Volt::actingAs($owner)
            ->test('pages.reports.inventory.index')
            ->set('status', 'invalid_status')
            ->assertSee('Select valid filters to view the inventory report.')
            ->assertDontSee('Inventory Breakdown');
    }

    public function test_empty_inventory_displays_empty_state(): void
    {
        $owner = $this->createUser('owner');

        Volt::actingAs($owner)
            ->test('pages.reports.inventory.index')
            ->assertSee('No inventory report data found.');
    }
}
