<?php

namespace Tests\Feature\Dashboard;

use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\Dashboard\DashboardService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $owner;

    private User $admin;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::factory()->create([
            'is_active' => true,
        ]);

        $this->owner = $this->createUserWithRole(
            'owner',
            $this->store
        );

        $this->admin = $this->createUserWithRole(
            'admin',
            $this->store
        );

        $this->cashier = $this->createUserWithRole(
            'cashier',
            $this->store
        );
    }

    private function createUserWithRole(
        string $roleSlug,
        ?Store $store = null
    ): User {
        $role = Role::query()->firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => ucfirst($roleSlug)]
        );

        return User::factory()->create([
            'role_id' => $role->id,
            'store_id' => $store?->id,
        ]);
    }

    private function createSale(
        Store $store,
        User $user,
        string $invoiceNumber,
        int $totalAmount,
        ?string $transactionDate = null,
        string $status = Sale::STATUS_COMPLETED
    ): Sale {
        return Sale::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'invoice_number' => $invoiceNumber,
            'transaction_date' => $transactionDate ?? now(),
            'status' => $status,
            'subtotal' => $totalAmount,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => $totalAmount,
        ]);
    }

    public function test_owner_can_access_dashboard(): void
    {
        $this->actingAs($this->owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan Outlet')
            ->assertSee('Penjualan Bersih Hari Ini')
            ->assertSee('Pengeluaran Hari Ini')
            ->assertSee('Nilai Inventaris')
            ->assertSee('Ringkasan Stok')
            ->assertSee('Laporan Penjualan')
            ->assertDontSee('Ringkasan Kasir');
    }

    public function test_admin_can_access_dashboard(): void
    {
        $this->actingAs($this->admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan Outlet')
            ->assertSee('Pengeluaran Hari Ini')
            ->assertSee('Nilai Inventaris')
            ->assertSee('Ringkasan Stok')
            ->assertDontSee('Ringkasan Kasir');
    }

    public function test_cashier_only_sees_cashier_dashboard(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan Kasir')
            ->assertSee('Penjualan Saya Hari Ini')
            ->assertSee('Transaksi Saya Hari Ini')
            ->assertSee('Status Shift')
            ->assertSee('Buka POS')
            ->assertSee('Riwayat Penjualan')
            ->assertDontSee('Ringkasan Outlet')
            ->assertDontSee('Pengeluaran Hari Ini')
            ->assertDontSee('Nilai Inventaris')
            ->assertDontSee('Laporan Penjualan')
            ->assertDontSee('Laporan Laba');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_user_without_dashboard_permission_is_forbidden(): void
    {
        $staff = $this->createUserWithRole(
            'staff',
            $this->store
        );

        $this->actingAs($staff)
            ->get(route('dashboard'))
            ->assertForbidden();
    }

    public function test_cashier_cannot_access_reports(): void
    {
        $this->actingAs($this->cashier)
            ->get(route('reports.sales.index'))
            ->assertForbidden();
    }

    public function test_owner_and_admin_see_store_sales(): void
    {
        $otherCashier = $this->createUserWithRole(
            'cashier',
            $this->store
        );

        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-DASHBOARD-A',
            75000
        );

        $this->createSale(
            $this->store,
            $otherCashier,
            'INV-DASHBOARD-B',
            125000
        );

        $dashboard = app(DashboardService::class);

        foreach ([$this->owner, $this->admin] as $user) {
            $data = $dashboard->generate($user);

            $this->assertTrue($data['has_active_store']);

            $this->assertSame(
                2,
                $data['sales']['total_transactions']
            );

            $this->assertEquals(
                200000,
                $data['sales']['net_sales']
            );

            $this->assertNotNull($data['expenses']);

            $this->assertNotNull($data['inventory']);
        }
    }

    public function test_cashier_only_sees_own_sales(): void
    {
        $otherCashier = $this->createUserWithRole(
            'cashier',
            $this->store
        );

        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-DASHBOARD-OWN',
            75000
        );

        $this->createSale(
            $this->store,
            $otherCashier,
            'INV-DASHBOARD-OTHER',
            125000
        );

        $data = app(DashboardService::class)
            ->generate($this->cashier);

        $this->assertSame(
            1,
            $data['sales']['total_transactions']
        );

        $this->assertEquals(
            75000,
            $data['sales']['net_sales']
        );

        $this->assertNull($data['expenses']);

        $this->assertNull($data['inventory']);

        $this->actingAs($this->cashier)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Rp75.000')
            ->assertDontSee('Rp200.000')
            ->assertDontSee('Rp125.000');
    }

    public function test_dashboard_only_contains_current_store_sales(): void
    {
        $otherStore = Store::factory()->create([
            'is_active' => true,
        ]);

        $otherCashier = $this->createUserWithRole(
            'cashier',
            $otherStore
        );

        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-DASHBOARD-CURRENT-STORE',
            75000
        );

        $this->createSale(
            $otherStore,
            $otherCashier,
            'INV-DASHBOARD-OTHER-STORE',
            500000
        );

        $dashboard = app(DashboardService::class);

        foreach ([$this->owner, $this->admin] as $user) {
            $data = $dashboard->generate($user);

            $this->assertSame(
                1,
                $data['sales']['total_transactions']
            );

            $this->assertEquals(
                75000,
                $data['sales']['net_sales']
            );
        }
    }

    public function test_dashboard_only_counts_today_completed_sales(): void
    {
        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-DASHBOARD-TODAY',
            75000
        );

        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-DASHBOARD-YESTERDAY',
            125000,
            now()->subDay()->toDateTimeString()
        );

        $this->createSale(
            $this->store,
            $this->cashier,
            'INV-DASHBOARD-DRAFT',
            500000,
            null,
            Sale::STATUS_DRAFT
        );

        $data = app(DashboardService::class)
            ->generate($this->owner);

        $this->assertSame(
            1,
            $data['sales']['total_transactions']
        );

        $this->assertEquals(
            75000,
            $data['sales']['net_sales']
        );
    }

    public function test_dashboard_displays_only_current_store_identity(): void
    {
        $this->store->update([
            'name' => 'Toko Dashboard Utama',
            'code' => 'STORE-DASH-001',
        ]);

        $otherStore = Store::factory()->create([
            'name' => 'Toko Dashboard Lain',
            'code' => 'STORE-DASH-002',
            'is_active' => true,
        ]);

        $dashboard = app(DashboardService::class);

        foreach ([$this->owner, $this->admin, $this->cashier] as $user) {
            $data = $dashboard->generate($user);

            $this->assertSame([
                'name' => $this->store->name,
                'code' => $this->store->code,
            ], $data['store']);

            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee($this->store->name)
                ->assertSee($this->store->code)
                ->assertDontSee($otherStore->name)
                ->assertDontSee($otherStore->code);
        }
    }

    public function test_dashboard_handles_empty_sales(): void
    {
        $data = app(DashboardService::class)
            ->generate($this->owner);

        $this->assertTrue($data['has_active_store']);

        $this->assertSame(
            0,
            $data['sales']['total_transactions']
        );

        $this->assertEquals(
            0,
            $data['sales']['net_sales']
        );

        $this->actingAs($this->owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Rp0');
    }

    public function test_service_returns_empty_data_when_store_is_inactive(): void
    {
        $this->store->update([
            'is_active' => false,
        ]);

        $data = app(DashboardService::class)
            ->generate($this->cashier);

        $this->assertFalse($data['has_active_store']);

        $this->assertFalse($data['has_active_store']);

        $this->assertNull($data['store']);

        $this->assertNull($data['sales']);

        $this->assertNull($data['expenses']);

        $this->assertNull($data['inventory']);

        $this->assertNull($data['active_shift']);
    }

    public function test_service_returns_empty_data_when_user_has_no_store(): void
    {
        $owner = $this->createUserWithRole('owner');

        $data = app(DashboardService::class)
            ->generate($owner);

        $this->assertFalse($data['has_active_store']);

        $this->assertFalse($data['has_active_store']);

        $this->assertNull($data['store']);

        $this->assertNull($data['sales']);

        $this->assertNull($data['expenses']);

        $this->assertNull($data['inventory']);

        $this->assertNull($data['active_shift']);
    }

    public function test_service_rejects_unauthorized_user(): void
    {
        $staff = $this->createUserWithRole(
            'staff',
            $this->store
        );

        $this->expectException(
            AuthorizationException::class
        );

        app(DashboardService::class)->generate($staff);
    }
}
