<?php

namespace Tests\Feature\Reports;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Store;
use App\Models\User;
use App\Services\Reports\ExpenseReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ExpenseReportService $service;

    private Store $store;

    private User $user;

    private ExpenseCategory $category;

    private PaymentMethod $paymentMethod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ExpenseReportService::class);
        $this->store = Store::factory()->create();
        $this->user = User::factory()->create();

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

    private function createExpense(array $attributes = []): Expense
    {
        return Expense::create(array_merge([
            'store_id' => $this->store->id,
            'expense_category_id' => $this->category->id,
            'payment_method_id' => $this->paymentMethod->id,
            'created_by' => $this->user->id,
            'expense_date' => '2026-12-25',
            'amount' => 350000,
            'description' => null,
        ], $attributes));
    }

    public function test_summary_calculates_expenses_and_category_totals(): void
    {
        $electricity = ExpenseCategory::create([
            'store_id' => $this->store->id,
            'name' => 'Electricity',
            'is_active' => true,
        ]);

        $this->createExpense([
            'amount' => 350000,
        ]);

        $this->createExpense([
            'expense_category_id' => $electricity->id,
            'amount' => 250000,
        ]);

        $summary = $this->service->generate(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31'
        );

        $this->assertEquals(2, $summary['total_transactions']);
        $this->assertEquals(600000, $summary['total_expenses']);
        $this->assertEquals(300000, $summary['average_expense']);

        $categories = $summary['categories']
            ->keyBy('expense_category_id');

        $this->assertCount(2, $categories);

        $this->assertEquals(
            350000,
            $categories[$this->category->id]->total_expenses
        );

        $this->assertEquals(
            250000,
            $categories[$electricity->id]->total_expenses
        );

        $this->assertEquals(
            1,
            $categories[$this->category->id]->total_transactions
        );

        $this->assertTrue(
            $categories[$this->category->id]
                ->relationLoaded('expenseCategory')
        );
    }

    public function test_expenses_are_filtered_by_inclusive_date_range(): void
    {
        $this->createExpense([
            'expense_date' => '2026-11-30',
            'amount' => 100000,
        ]);

        $this->createExpense([
            'expense_date' => '2026-12-01',
            'amount' => 200000,
        ]);

        $this->createExpense([
            'expense_date' => '2026-12-31',
            'amount' => 300000,
        ]);

        $this->createExpense([
            'expense_date' => '2027-01-01',
            'amount' => 400000,
        ]);

        $summary = $this->service->generate(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31'
        );

        $expenses = $this->service->expenses(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31'
        );

        $this->assertEquals(2, $summary['total_transactions']);
        $this->assertEquals(500000, $summary['total_expenses']);
        $this->assertSame(2, $expenses->total());
    }

    public function test_expenses_are_isolated_by_store(): void
    {
        $otherStore = Store::factory()->create();

        $otherCategory = ExpenseCategory::create([
            'store_id' => $otherStore->id,
            'name' => 'Internet',
            'is_active' => true,
        ]);

        $this->createExpense([
            'amount' => 350000,
        ]);

        $this->createExpense([
            'store_id' => $otherStore->id,
            'expense_category_id' => $otherCategory->id,
            'amount' => 900000,
        ]);

        $summary = $this->service->generate(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31'
        );

        $expenses = $this->service->expenses(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31'
        );

        $this->assertEquals(1, $summary['total_transactions']);
        $this->assertEquals(350000, $summary['total_expenses']);
        $this->assertCount(1, $summary['categories']);

        $this->assertSame(1, $expenses->total());
        $this->assertEquals(
            $this->store->id,
            $expenses->first()->store_id
        );
    }

    public function test_expenses_can_be_filtered_by_category(): void
    {
        $otherCategory = ExpenseCategory::create([
            'store_id' => $this->store->id,
            'name' => 'Electricity',
            'is_active' => true,
        ]);

        $this->createExpense([
            'amount' => 350000,
        ]);

        $this->createExpense([
            'expense_category_id' => $otherCategory->id,
            'amount' => 250000,
        ]);

        $summary = $this->service->generate(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31',
            categoryId: $otherCategory->id
        );

        $expenses = $this->service->expenses(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31',
            categoryId: $otherCategory->id
        );

        $this->assertEquals(1, $summary['total_transactions']);
        $this->assertEquals(250000, $summary['total_expenses']);
        $this->assertEquals(250000, $summary['average_expense']);

        $this->assertSame(1, $expenses->total());

        $this->assertEquals(
            $otherCategory->id,
            $expenses->first()->expense_category_id
        );
    }

    public function test_expenses_can_be_filtered_by_payment_method(): void
    {
        $transfer = PaymentMethod::create([
            'name' => 'Bank Transfer',
            'code' => 'transfer',
            'is_active' => true,
        ]);

        $this->createExpense([
            'amount' => 350000,
        ]);

        $this->createExpense([
            'payment_method_id' => $transfer->id,
            'amount' => 250000,
        ]);

        $summary = $this->service->generate(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31',
            paymentMethodId: $transfer->id
        );

        $expenses = $this->service->expenses(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31',
            paymentMethodId: $transfer->id
        );

        $this->assertEquals(1, $summary['total_transactions']);
        $this->assertEquals(250000, $summary['total_expenses']);

        $this->assertSame(1, $expenses->total());

        $this->assertEquals(
            $transfer->id,
            $expenses->first()->payment_method_id
        );
    }

    public function test_category_and_payment_method_filters_work_together(): void
    {
        $otherCategory = ExpenseCategory::create([
            'store_id' => $this->store->id,
            'name' => 'Electricity',
            'is_active' => true,
        ]);

        $transfer = PaymentMethod::create([
            'name' => 'Bank Transfer',
            'code' => 'transfer',
            'is_active' => true,
        ]);

        $this->createExpense([
            'amount' => 350000,
        ]);

        $this->createExpense([
            'payment_method_id' => $transfer->id,
            'amount' => 100000,
        ]);

        $this->createExpense([
            'expense_category_id' => $otherCategory->id,
            'payment_method_id' => $transfer->id,
            'amount' => 250000,
        ]);

        $summary = $this->service->generate(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31',
            categoryId: $otherCategory->id,
            paymentMethodId: $transfer->id
        );

        $expenses = $this->service->expenses(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31',
            categoryId: $otherCategory->id,
            paymentMethodId: $transfer->id
        );

        $this->assertEquals(1, $summary['total_transactions']);
        $this->assertEquals(250000, $summary['total_expenses']);
        $this->assertSame(1, $expenses->total());
    }

    public function test_expenses_are_paginated_and_load_required_relations(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->createExpense([
                'amount' => 10000,
            ]);
        }

        $expenses = $this->service->expenses(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31',
            perPage: 10
        );

        $this->assertSame(12, $expenses->total());
        $this->assertSame(10, $expenses->count());
        $this->assertSame(2, $expenses->lastPage());

        $expense = $expenses->first();

        $this->assertTrue($expense->relationLoaded('expenseCategory'));
        $this->assertTrue($expense->relationLoaded('paymentMethod'));
        $this->assertTrue($expense->relationLoaded('creator'));
    }

    public function test_empty_report_returns_zero_totals(): void
    {
        $summary = $this->service->generate(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31'
        );

        $expenses = $this->service->expenses(
            storeId: $this->store->id,
            dateFrom: '2026-12-01',
            dateTo: '2026-12-31'
        );

        $this->assertEquals(0, $summary['total_transactions']);
        $this->assertEquals(0, $summary['total_expenses']);
        $this->assertEquals(0, $summary['average_expense']);
        $this->assertCount(0, $summary['categories']);
        $this->assertSame(0, $expenses->total());
    }
}
