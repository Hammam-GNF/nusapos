<?php

namespace App\Services\Reports;

use App\Models\Expense;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ExpenseReportService
{
    /**
     * Generate the expense report summary and category breakdown.
     *
     * All calculations apply to the entire filtered dataset,
     * independently of table pagination.
     *
     * @return array{
     *     total_transactions: int,
     *     total_expenses: int,
     *     average_expense: int,
     *     categories: Collection
     * }
     */
    public function generate(
        int $storeId,
        string $dateFrom,
        string $dateTo,
        ?int $categoryId = null,
        ?int $paymentMethodId = null,
    ): array {
        $query = $this->expenseQuery(
            $storeId,
            $dateFrom,
            $dateTo,
            $categoryId,
            $paymentMethodId
        );

        $summary = (clone $query)
            ->selectRaw('COUNT(*) as total_transactions')
            ->selectRaw('COALESCE(SUM(amount), 0) as total_expenses')
            ->first();

        $totalTransactions = (int) $summary->total_transactions;
        $totalExpenses = (int) $summary->total_expenses;

        $averageExpense = $totalTransactions > 0
            ? (int) round($totalExpenses / $totalTransactions)
            : 0;

        return [
            'total_transactions' => $totalTransactions,
            'total_expenses' => $totalExpenses,
            'average_expense' => $averageExpense,
            'categories' => $this->categoryBreakdown($query),
        ];
    }

    /**
     * Get paginated expense transactions.
     */
    public function expenses(
        int $storeId,
        string $dateFrom,
        string $dateTo,
        ?int $categoryId = null,
        ?int $paymentMethodId = null,
        int $perPage = 10,
    ): LengthAwarePaginator {
        return $this->expenseQuery(
            $storeId,
            $dateFrom,
            $dateTo,
            $categoryId,
            $paymentMethodId
        )
            ->with([
                'expenseCategory',
                'paymentMethod',
                'creator',
            ])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Build the shared store-scoped expense query.
     *
     * Dates and filter IDs must be validated by the caller.
     */
    private function expenseQuery(
        int $storeId,
        string $dateFrom,
        string $dateTo,
        ?int $categoryId,
        ?int $paymentMethodId,
    ): Builder {
        return Expense::query()
            ->where('store_id', $storeId)
            ->whereDate('expense_date', '>=', $dateFrom)
            ->whereDate('expense_date', '<=', $dateTo)
            ->when(
                $categoryId !== null,
                fn (Builder $query) => $query->where(
                    'expense_category_id',
                    $categoryId
                )
            )
            ->when(
                $paymentMethodId !== null,
                fn (Builder $query) => $query->where(
                    'payment_method_id',
                    $paymentMethodId
                )
            );
    }

    /**
     * Group filtered expenses by category.
     *
     * Historical categories remain included even when inactive.
     */
    private function categoryBreakdown(
        Builder $query
    ): Collection {
        return (clone $query)
            ->select('expense_category_id')
            ->selectRaw('COUNT(*) as total_transactions')
            ->selectRaw('COALESCE(SUM(amount), 0) as total_expenses')
            ->with('expenseCategory')
            ->groupBy('expense_category_id')
            ->orderByDesc('total_expenses')
            ->orderBy('expense_category_id')
            ->get();
    }
}
