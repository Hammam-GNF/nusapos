<?php

namespace Tests\Feature\Reports;

use App\Models\Role;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\Store;
use App\Models\User;
use App\Services\Reports\SalesReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $saleSequence = 0;

    private int $returnSequence = 0;

    private function createUser(
        Store $store,
        string $role = 'cashier',
    ): User {
        $roleModel = Role::firstOrCreate(
            ['slug' => $role],
            ['name' => ucfirst($role)],
        );

        return User::factory()->create([
            'store_id' => $store->id,
            'role_id' => $roleModel->id,
            'email_verified_at' => now(),
        ]);
    }

    private function createSale(
        Store $store,
        User $cashier,
        string $date,
        int $amount,
        string $status = Sale::STATUS_COMPLETED,
    ): Sale {
        $this->saleSequence++;

        return Sale::create([
            'store_id' => $store->id,
            'user_id' => $cashier->id,
            'invoice_number' => 'INV-REPORT-' . $this->saleSequence,
            'transaction_date' => $date,
            'status' => $status,
            'subtotal' => $amount,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => $amount,
        ]);
    }

    private function createReturn(
        Sale $sale,
        User $processor,
        string $date,
        int $amount,
        string $status = SalesReturn::STATUS_COMPLETED,
    ): SalesReturn {
        $this->returnSequence++;

        return SalesReturn::create([
            'sale_id' => $sale->id,
            'user_id' => $processor->id,
            'return_number' => 'RET-REPORT-' . $this->returnSequence,
            'return_date' => $date,
            'reason' => 'Sales report testing.',
            'total_amount' => $amount,
            'status' => $status,
        ]);
    }

    public function test_report_is_empty_when_no_transactions_exist(): void
    {
        $store = Store::factory()->create();

        $report = app(SalesReportService::class)->generate(
            $store->id,
            '2026-12-01',
            '2026-12-31',
        );

        $this->assertSame(0, $report['total_transactions']);
        $this->assertSame(0, $report['gross_sales']);
        $this->assertSame(0, $report['total_returns']);
        $this->assertSame(0, $report['net_sales']);
        $this->assertSame(0, $report['average_transaction']);
        $this->assertTrue($report['daily']->isEmpty());
    }

    public function test_report_calculates_completed_sales(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->createUser($store);

        $this->createSale(
            $store,
            $cashier,
            '2026-12-20 09:00:00',
            100000,
        );

        $this->createSale(
            $store,
            $cashier,
            '2026-12-20 14:00:00',
            150000,
        );

        $report = app(SalesReportService::class)->generate(
            $store->id,
            '2026-12-20',
            '2026-12-20',
        );

        $this->assertSame(2, $report['total_transactions']);
        $this->assertSame(250000, $report['gross_sales']);
        $this->assertSame(0, $report['total_returns']);
        $this->assertSame(250000, $report['net_sales']);
        $this->assertSame(125000, $report['average_transaction']);

        $this->assertCount(1, $report['daily']);

        $this->assertSame([
            'date' => '2026-12-20',
            'total_transactions' => 2,
            'gross_sales' => 250000,
            'total_returns' => 0,
            'net_sales' => 250000,
        ], $report['daily']->first());
    }

    public function test_report_includes_partial_and_full_returns(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->createUser($store);
        $admin = $this->createUser($store, 'admin');

        $partialSale = $this->createSale(
            $store,
            $cashier,
            '2026-12-20 09:00:00',
            100000,
            Sale::STATUS_PARTIALLY_RETURNED,
        );

        $fullSale = $this->createSale(
            $store,
            $cashier,
            '2026-12-20 10:00:00',
            150000,
            Sale::STATUS_RETURNED,
        );

        $this->createReturn(
            $partialSale,
            $admin,
            '2026-12-20 11:00:00',
            25000,
        );

        $this->createReturn(
            $fullSale,
            $admin,
            '2026-12-20 12:00:00',
            150000,
        );

        $report = app(SalesReportService::class)->generate(
            $store->id,
            '2026-12-20',
            '2026-12-20',
        );

        $this->assertSame(2, $report['total_transactions']);
        $this->assertSame(250000, $report['gross_sales']);
        $this->assertSame(175000, $report['total_returns']);
        $this->assertSame(75000, $report['net_sales']);
        $this->assertSame(125000, $report['average_transaction']);

        $this->assertSame(
            75000,
            $report['daily']->first()['net_sales'],
        );
    }

    public function test_report_filters_by_original_cashier(): void
    {
        $store = Store::factory()->create();

        $cashierA = $this->createUser($store);
        $cashierB = $this->createUser($store);
        $admin = $this->createUser($store, 'admin');

        $saleA = $this->createSale(
            $store,
            $cashierA,
            '2026-12-20 09:00:00',
            100000,
            Sale::STATUS_PARTIALLY_RETURNED,
        );

        $saleB = $this->createSale(
            $store,
            $cashierB,
            '2026-12-20 10:00:00',
            200000,
            Sale::STATUS_PARTIALLY_RETURNED,
        );

        $this->createReturn(
            $saleA,
            $admin,
            '2026-12-20 11:00:00',
            20000,
        );

        $this->createReturn(
            $saleB,
            $admin,
            '2026-12-20 12:00:00',
            50000,
        );

        $report = app(SalesReportService::class)->generate(
            $store->id,
            '2026-12-20',
            '2026-12-20',
            $cashierA->id,
        );

        $this->assertSame(1, $report['total_transactions']);
        $this->assertSame(100000, $report['gross_sales']);
        $this->assertSame(20000, $report['total_returns']);
        $this->assertSame(80000, $report['net_sales']);
        $this->assertSame(100000, $report['average_transaction']);
    }

    public function test_report_is_isolated_by_store(): void
    {
        $storeA = Store::factory()->create();
        $storeB = Store::factory()->create();

        $cashierA = $this->createUser($storeA);
        $cashierB = $this->createUser($storeB);

        $saleA = $this->createSale(
            $storeA,
            $cashierA,
            '2026-12-20 09:00:00',
            100000,
            Sale::STATUS_PARTIALLY_RETURNED,
        );

        $saleB = $this->createSale(
            $storeB,
            $cashierB,
            '2026-12-20 10:00:00',
            500000,
            Sale::STATUS_PARTIALLY_RETURNED,
        );

        $this->createReturn(
            $saleA,
            $cashierA,
            '2026-12-20 11:00:00',
            10000,
        );

        $this->createReturn(
            $saleB,
            $cashierB,
            '2026-12-20 12:00:00',
            200000,
        );

        $report = app(SalesReportService::class)->generate(
            $storeA->id,
            '2026-12-20',
            '2026-12-20',
        );

        $this->assertSame(1, $report['total_transactions']);
        $this->assertSame(100000, $report['gross_sales']);
        $this->assertSame(10000, $report['total_returns']);
        $this->assertSame(90000, $report['net_sales']);

        $this->assertCount(1, $report['daily']);
        $this->assertSame(
            90000,
            $report['daily']->first()['net_sales'],
        );
    }

    public function test_report_excludes_draft_sales(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->createUser($store);

        $this->createSale(
            $store,
            $cashier,
            '2026-12-20 09:00:00',
            100000,
        );

        $this->createSale(
            $store,
            $cashier,
            '2026-12-20 10:00:00',
            500000,
            Sale::STATUS_DRAFT,
        );

        $report = app(SalesReportService::class)->generate(
            $store->id,
            '2026-12-20',
            '2026-12-20',
        );

        $this->assertSame(1, $report['total_transactions']);
        $this->assertSame(100000, $report['gross_sales']);
        $this->assertSame(100000, $report['net_sales']);
    }

    public function test_report_includes_both_date_boundaries(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->createUser($store);

        $this->createSale(
            $store,
            $cashier,
            '2026-12-19 23:59:59',
            10000,
        );

        $this->createSale(
            $store,
            $cashier,
            '2026-12-20 00:00:00',
            20000,
        );

        $this->createSale(
            $store,
            $cashier,
            '2026-12-21 23:59:59',
            30000,
        );

        $this->createSale(
            $store,
            $cashier,
            '2026-12-22 00:00:00',
            40000,
        );

        $report = app(SalesReportService::class)->generate(
            $store->id,
            '2026-12-20',
            '2026-12-21',
        );

        $this->assertSame(2, $report['total_transactions']);
        $this->assertSame(50000, $report['gross_sales']);
        $this->assertSame(25000, $report['average_transaction']);

        $this->assertSame(
            ['2026-12-20', '2026-12-21'],
            $report['daily']->pluck('date')->all(),
        );
    }

    public function test_returns_use_return_date_not_original_sale_date(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->createUser($store);
        $admin = $this->createUser($store, 'admin');

        $sale = $this->createSale(
            $store,
            $cashier,
            '2026-12-19 09:00:00',
            100000,
            Sale::STATUS_PARTIALLY_RETURNED,
        );

        $this->createReturn(
            $sale,
            $admin,
            '2026-12-20 10:00:00',
            30000,
        );

        $report = app(SalesReportService::class)->generate(
            $store->id,
            '2026-12-20',
            '2026-12-20',
        );

        $this->assertSame(0, $report['total_transactions']);
        $this->assertSame(0, $report['gross_sales']);
        $this->assertSame(30000, $report['total_returns']);
        $this->assertSame(-30000, $report['net_sales']);
        $this->assertSame(0, $report['average_transaction']);

        $this->assertSame([
            'date' => '2026-12-20',
            'total_transactions' => 0,
            'gross_sales' => 0,
            'total_returns' => 30000,
            'net_sales' => -30000,
        ], $report['daily']->first());
    }

    public function test_report_combines_daily_sales_and_returns(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->createUser($store);
        $admin = $this->createUser($store, 'admin');

        $sale = $this->createSale(
            $store,
            $cashier,
            '2026-12-20 09:00:00',
            100000,
            Sale::STATUS_PARTIALLY_RETURNED,
        );

        $this->createSale(
            $store,
            $cashier,
            '2026-12-21 09:00:00',
            200000,
        );

        $this->createReturn(
            $sale,
            $admin,
            '2026-12-21 10:00:00',
            25000,
        );

        $this->createReturn(
            $sale,
            $admin,
            '2026-12-22 10:00:00',
            15000,
        );

        $report = app(SalesReportService::class)->generate(
            $store->id,
            '2026-12-20',
            '2026-12-22',
        );

        $this->assertSame(2, $report['total_transactions']);
        $this->assertSame(300000, $report['gross_sales']);
        $this->assertSame(40000, $report['total_returns']);
        $this->assertSame(260000, $report['net_sales']);

        $this->assertSame([
            [
                'date' => '2026-12-20',
                'total_transactions' => 1,
                'gross_sales' => 100000,
                'total_returns' => 0,
                'net_sales' => 100000,
            ],
            [
                'date' => '2026-12-21',
                'total_transactions' => 1,
                'gross_sales' => 200000,
                'total_returns' => 25000,
                'net_sales' => 175000,
            ],
            [
                'date' => '2026-12-22',
                'total_transactions' => 0,
                'gross_sales' => 0,
                'total_returns' => 15000,
                'net_sales' => -15000,
            ],
        ], $report['daily']->all());
    }
}
