<?php

namespace Tests\Feature\Reports;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\Store;
use App\Models\User;
use App\Services\Reports\ProfitReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfitReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProfitReportService $service;

    private Store $store;

    private User $user;

    private Product $product;

    private ExpenseCategory $category;

    private PaymentMethod $paymentMethod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ProfitReportService::class);

        $this->store = Store::factory()->create();
        $this->user = User::factory()->create();
        $this->product = Product::factory()->create();

        $this->category = ExpenseCategory::create([
            'store_id' => $this->store->id,
            'name' => 'Internet',
            'is_active' => true,
        ]);

        $this->paymentMethod = PaymentMethod::create([
            'name' => 'Cash',
            'code' => 'cash',
            'is_active' => true,
        ]);
    }

    private function createSale(array $attributes = []): Sale
    {
        return Sale::create(array_merge([
            'store_id' => $this->store->id,
            'user_id' => $this->user->id,
            'invoice_number' => 'INV-'.uniqid(),
            'transaction_date' => '2026-12-15 10:00:00',
            'status' => Sale::STATUS_COMPLETED,
            'subtotal' => 100000,
            'discount_amount' => 0,
            'tax_amount' => 10000,
            'total_amount' => 110000,
        ], $attributes));
    }

    private function createItem(
        Sale $sale,
        array $attributes = [],
    ): SaleItem {
        return SaleItem::create(array_merge([
            'sale_id' => $sale->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'sku' => $this->product->sku,
            'quantity' => '10.000',
            'unit_price' => 10000,
            'unit_cost' => 6000,
            'discount_amount' => 0,
            'subtotal' => 100000,
        ], $attributes));
    }

    private function createReturn(
        Sale $sale,
        SaleItem $item,
        string $date,
        int $amount,
        string $quantity,
        int $subtotal,
        string $disposition = SalesReturnItem::DISPOSITION_RESTOCK,
    ): SalesReturn {
        $return = SalesReturn::create([
            'sale_id' => $sale->id,
            'user_id' => $this->user->id,
            'return_number' => 'RET-'.uniqid(),
            'return_date' => $date,
            'reason' => 'Test return',
            'total_amount' => $amount,
            'status' => SalesReturn::STATUS_COMPLETED,
        ]);

        SalesReturnItem::create([
            'sales_return_id' => $return->id,
            'sale_item_id' => $item->id,
            'quantity' => $quantity,
            'unit_price' => $item->unit_price,
            'subtotal' => $subtotal,
            'stock_disposition' => $disposition,
        ]);

        return $return;
    }

    private function createExpense(array $attributes = []): Expense
    {
        return Expense::create(array_merge([
            'store_id' => $this->store->id,
            'expense_category_id' => $this->category->id,
            'payment_method_id' => $this->paymentMethod->id,
            'created_by' => $this->user->id,
            'expense_date' => '2026-12-15',
            'amount' => 10000,
            'description' => null,
        ], $attributes));
    }

    private function report(
        string $dateFrom = '2026-12-01',
        string $dateTo = '2026-12-31',
    ): array {
        return $this->service->generate(
            storeId: $this->store->id,
            dateFrom: $dateFrom,
            dateTo: $dateTo
        );
    }

    public function test_calculates_profit_excluding_tax(): void
    {
        $sale = $this->createSale();
        $this->createItem($sale);
        $this->createExpense();

        $report = $this->report();

        $this->assertSame(100000, $report['sales_revenue']);
        $this->assertSame(0, $report['return_revenue']);
        $this->assertSame(100000, $report['net_revenue']);
        $this->assertSame(60000, $report['sales_cost']);
        $this->assertSame(60000, $report['net_cost']);
        $this->assertSame(40000, $report['gross_profit']);
        $this->assertSame(10000, $report['total_expenses']);
        $this->assertSame(30000, $report['operating_profit']);
    }

    public function test_restock_return_recovers_cost(): void
    {
        $sale = $this->createSale([
            'status' => Sale::STATUS_PARTIALLY_RETURNED,
        ]);

        $item = $this->createItem($sale);

        $this->createReturn(
            $sale,
            $item,
            '2026-12-20 10:00:00',
            22000,
            '2.000',
            20000
        );

        $report = $this->report();

        $this->assertSame(20000, $report['return_revenue']);
        $this->assertSame(80000, $report['net_revenue']);
        $this->assertSame(12000, $report['recovered_cost']);
        $this->assertSame(48000, $report['net_cost']);
        $this->assertSame(32000, $report['gross_profit']);
    }

    public function test_damaged_return_does_not_recover_cost(): void
    {
        $sale = $this->createSale([
            'status' => Sale::STATUS_PARTIALLY_RETURNED,
        ]);

        $item = $this->createItem($sale);

        $this->createReturn(
            $sale,
            $item,
            '2026-12-20 10:00:00',
            22000,
            '2.000',
            20000,
            SalesReturnItem::DISPOSITION_DAMAGED
        );

        $report = $this->report();

        $this->assertSame(20000, $report['return_revenue']);
        $this->assertSame(0, $report['recovered_cost']);
        $this->assertSame(60000, $report['net_cost']);
        $this->assertSame(20000, $report['gross_profit']);
    }

    public function test_returns_are_recognized_in_return_period(): void
    {
        $sale = $this->createSale([
            'transaction_date' => '2026-11-20 10:00:00',
            'status' => Sale::STATUS_RETURNED,
        ]);

        $item = $this->createItem($sale);

        $this->createReturn(
            $sale,
            $item,
            '2026-12-10 10:00:00',
            110000,
            '10.000',
            100000
        );

        $report = $this->report();

        $this->assertSame(0, $report['sales_revenue']);
        $this->assertSame(100000, $report['return_revenue']);
        $this->assertSame(-100000, $report['net_revenue']);
        $this->assertSame(60000, $report['recovered_cost']);
        $this->assertSame(-60000, $report['net_cost']);
        $this->assertSame(-40000, $report['gross_profit']);
    }

    public function test_excludes_drafts_and_outside_dates(): void
    {
        $draft = $this->createSale([
            'status' => Sale::STATUS_DRAFT,
        ]);

        $this->createItem($draft);

        $before = $this->createSale([
            'transaction_date' => '2026-11-30 23:59:59',
        ]);

        $this->createItem($before);

        $after = $this->createSale([
            'transaction_date' => '2027-01-01 00:00:00',
        ]);

        $this->createItem($after);

        $this->createExpense([
            'expense_date' => '2026-11-30',
        ]);

        $this->createExpense([
            'expense_date' => '2027-01-01',
        ]);

        $report = $this->report();

        $this->assertSame(0, $report['sales_revenue']);
        $this->assertSame(0, $report['sales_cost']);
        $this->assertSame(0, $report['total_expenses']);
        $this->assertSame(0, $report['operating_profit']);
    }

    public function test_date_boundaries_are_inclusive(): void
    {
        $first = $this->createSale([
            'transaction_date' => '2026-12-01 00:00:00',
        ]);

        $last = $this->createSale([
            'transaction_date' => '2026-12-31 23:59:59',
        ]);

        $this->createItem($first);
        $this->createItem($last);

        $this->createExpense(['expense_date' => '2026-12-01']);
        $this->createExpense(['expense_date' => '2026-12-31']);

        $report = $this->report();

        $this->assertSame(200000, $report['sales_revenue']);
        $this->assertSame(120000, $report['sales_cost']);
        $this->assertSame(20000, $report['total_expenses']);
        $this->assertSame(60000, $report['operating_profit']);
    }

    public function test_report_is_isolated_by_store(): void
    {
        $otherStore = Store::factory()->create();

        $otherCategory = ExpenseCategory::create([
            'store_id' => $otherStore->id,
            'name' => 'Other Expense',
            'is_active' => true,
        ]);

        $sale = $this->createSale();
        $this->createItem($sale);
        $this->createExpense();

        $otherSale = $this->createSale([
            'store_id' => $otherStore->id,
            'status' => Sale::STATUS_PARTIALLY_RETURNED,
        ]);

        $otherItem = $this->createItem($otherSale);

        $this->createReturn(
            $otherSale,
            $otherItem,
            '2026-12-20 10:00:00',
            22000,
            '2.000',
            20000
        );

        $this->createExpense([
            'store_id' => $otherStore->id,
            'expense_category_id' => $otherCategory->id,
            'amount' => 500000,
        ]);

        $report = $this->report();

        $this->assertSame(100000, $report['sales_revenue']);
        $this->assertSame(0, $report['return_revenue']);
        $this->assertSame(0, $report['recovered_cost']);
        $this->assertSame(60000, $report['sales_cost']);
        $this->assertSame(10000, $report['total_expenses']);
        $this->assertSame(30000, $report['operating_profit']);
    }

    public function test_fractional_quantity_uses_half_up_rounding(): void
    {
        $sale = $this->createSale();

        $this->createItem($sale, [
            'quantity' => '0.500',
            'unit_cost' => 6001,
        ]);

        $report = $this->report();

        $this->assertSame(3001, $report['sales_cost']);
    }

    public function test_empty_report_returns_zero_totals(): void
    {
        $report = $this->report();

        foreach ($report as $value) {
            $this->assertSame(0, $value);
        }
    }
}
