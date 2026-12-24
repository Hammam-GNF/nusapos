<?php

namespace Tests\Feature\Reports;

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProfitReportTest extends TestCase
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

    public function test_owner_can_access_profit_report(): void
    {
        $owner = $this->createUser('owner');

        $this->actingAs($owner)
            ->get(route('reports.profit.index'))
            ->assertOk()
            ->assertSee('Profit Report')
            ->assertSee('Net Revenue')
            ->assertSee('Gross Profit')
            ->assertSee('Total Expenses')
            ->assertSee('Estimated Operating Profit')
            ->assertSee('Profit Calculation Breakdown');
    }

    public function test_admin_can_access_profit_report(): void
    {
        $admin = $this->createUser('admin');

        $this->actingAs($admin)
            ->get(route('reports.profit.index'))
            ->assertOk()
            ->assertSee('Profit Report')
            ->assertSee('Profit Calculation Breakdown');
    }

    public function test_cashier_cannot_access_profit_report(): void
    {
        $cashier = $this->createUser('cashier');

        $this->actingAs($cashier)
            ->get(route('reports.profit.index'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.profit.index'))
            ->assertRedirect(route('login'));
    }

    public function test_owner_cannot_access_report_when_store_is_inactive(): void
    {
        $owner = $this->createUser('owner');

        $this->store->update([
            'is_active' => false,
        ]);

        $this->actingAs($owner)
            ->get(route('reports.profit.index'))
            ->assertForbidden();
    }

    public function test_owner_can_filter_report_by_date_and_reset_filters(): void
    {
        $owner = $this->createUser('owner');

        Volt::actingAs($owner)
            ->test('pages.reports.profit.index')
            ->assertSet('dateFrom', now()->startOfMonth()->toDateString())
            ->assertSet('dateTo', now()->toDateString())
            ->set('dateFrom', '2026-01-01')
            ->set('dateTo', '2026-01-31')
            ->assertSet('dateFrom', '2026-01-01')
            ->assertSet('dateTo', '2026-01-31')
            ->assertSee('Profit Calculation Breakdown')
            ->assertDontSee('Select a valid date range to view the profit report.')
            ->call('resetFilters')
            ->assertSet('dateFrom', now()->startOfMonth()->toDateString())
            ->assertSet('dateTo', now()->toDateString())
            ->assertSee('Profit Calculation Breakdown');
    }

    public function test_report_rejects_end_date_before_start_date(): void
    {
        $owner = $this->createUser('owner');

        Volt::actingAs($owner)
            ->test('pages.reports.profit.index')
            ->set('dateFrom', '2026-12-20')
            ->set('dateTo', '2026-12-01')
            ->assertSee('The end date must be on or after the start date.')
            ->assertSee('Select a valid date range to view the profit report.')
            ->assertDontSee('Profit Calculation Breakdown')
            ->call('resetFilters')
            ->assertSee('Profit Calculation Breakdown');
    }

    public function test_report_rejects_invalid_date_format(): void
    {
        $owner = $this->createUser('owner');

        Volt::actingAs($owner)
            ->test('pages.reports.profit.index')
            ->set('dateFrom', 'invalid-date')
            ->assertSee('The start date must be a valid date.')
            ->assertDontSee('Profit Calculation Breakdown');
    }

    public function test_report_rejects_empty_start_date(): void
    {
        $owner = $this->createUser('owner');

        Volt::actingAs($owner)
            ->test('pages.reports.profit.index')
            ->set('dateFrom', '')
            ->assertSee('The start date is required.')
            ->assertDontSee('Profit Calculation Breakdown');
    }

    public function test_empty_report_displays_zero_summary(): void
    {
        $owner = $this->createUser('owner');

        Volt::actingAs($owner)
            ->test('pages.reports.profit.index')
            ->assertSee('Profit Calculation Breakdown')
            ->assertSee('Rp0')
            ->assertDontSee('Select a valid date range to view the profit report.');
    }
}
