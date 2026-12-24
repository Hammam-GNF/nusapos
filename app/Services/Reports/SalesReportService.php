<?php

namespace App\Services\Reports;

use App\Models\Sale;
use App\Models\SalesReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SalesReportService
{
    /**
     * Generate a sales report for a store and date range.
     *
     * Dates must be validated by the calling component.
     *
     * @return array{
     *     total_transactions: int,
     *     gross_sales: int,
     *     total_returns: int,
     *     net_sales: int,
     *     average_transaction: int,
     *     daily: Collection
     * }
     */
    public function generate(
        int $storeId,
        string $dateFrom,
        string $dateTo,
        ?int $cashierId = null,
    ): array {
        $salesQuery = $this->salesQuery(
            $storeId,
            $dateFrom,
            $dateTo,
            $cashierId
        );

        $returnsQuery = $this->returnsQuery(
            $storeId,
            $dateFrom,
            $dateTo,
            $cashierId
        );

        $salesSummary = (clone $salesQuery)
            ->selectRaw('COUNT(*) as total_transactions')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as gross_sales')
            ->first();

        $totalTransactions = (int) $salesSummary->total_transactions;
        $grossSales = (int) $salesSummary->gross_sales;

        $totalReturns = (int) (clone $returnsQuery)
            ->sum('sales_returns.total_amount');

        $averageTransaction = $totalTransactions > 0
            ? (int) round($grossSales / $totalTransactions)
            : 0;

        return [
            'total_transactions' => $totalTransactions,
            'gross_sales' => $grossSales,
            'total_returns' => $totalReturns,
            'net_sales' => $grossSales - $totalReturns,
            'average_transaction' => $averageTransaction,
            'daily' => $this->dailyBreakdown(
                $salesQuery,
                $returnsQuery
            ),
        ];
    }

    /**
     * Successful sales, including partially or fully returned sales.
     */
    private function salesQuery(
        int $storeId,
        string $dateFrom,
        string $dateTo,
        ?int $cashierId,
    ): Builder {
        return Sale::query()
            ->where('store_id', $storeId)
            ->whereIn('status', [
                Sale::STATUS_COMPLETED,
                Sale::STATUS_PARTIALLY_RETURNED,
                Sale::STATUS_RETURNED,
            ])
            ->whereDate('transaction_date', '>=', $dateFrom)
            ->whereDate('transaction_date', '<=', $dateTo)
            ->when(
                $cashierId !== null,
                fn (Builder $query) => $query->where(
                    'user_id',
                    $cashierId
                )
            );
    }

    /**
     * Completed returns filtered by return date and original sale.
     */
    private function returnsQuery(
        int $storeId,
        string $dateFrom,
        string $dateTo,
        ?int $cashierId,
    ): Builder {
        return SalesReturn::query()
            ->where('status', SalesReturn::STATUS_COMPLETED)
            ->whereDate('return_date', '>=', $dateFrom)
            ->whereDate('return_date', '<=', $dateTo)
            ->whereHas('sale', function (Builder $query) use (
                $storeId,
                $cashierId,
            ): void {
                $query
                    ->where('store_id', $storeId)
                    ->whereIn('status', [
                        Sale::STATUS_COMPLETED,
                        Sale::STATUS_PARTIALLY_RETURNED,
                        Sale::STATUS_RETURNED,
                    ])
                    ->when(
                        $cashierId !== null,
                        fn (Builder $query) => $query->where(
                            'user_id',
                            $cashierId
                        )
                    );
            });
    }

    /**
     * Combine daily sales and returns without double counting.
     */
    private function dailyBreakdown(
        Builder $salesQuery,
        Builder $returnsQuery,
    ): Collection {
        $dailySales = (clone $salesQuery)
            ->selectRaw('DATE(transaction_date) as report_date')
            ->selectRaw('COUNT(*) as total_transactions')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as gross_sales')
            ->groupByRaw('DATE(transaction_date)')
            ->get()
            ->keyBy('report_date');

        $dailyReturns = (clone $returnsQuery)
            ->selectRaw('DATE(sales_returns.return_date) as report_date')
            ->selectRaw(
                'COALESCE(SUM(sales_returns.total_amount), 0) as total_returns'
            )
            ->groupByRaw('DATE(sales_returns.return_date)')
            ->get()
            ->keyBy('report_date');

        $dates = $dailySales
            ->keys()
            ->merge($dailyReturns->keys())
            ->unique()
            ->sort()
            ->values();

        return $dates->map(function (string $date) use (
            $dailySales,
            $dailyReturns,
        ): array {
            $sales = $dailySales->get($date);
            $returns = $dailyReturns->get($date);

            $grossSales = (int) ($sales?->gross_sales ?? 0);
            $totalReturns = (int) ($returns?->total_returns ?? 0);

            return [
                'date' => $date,
                'total_transactions' => (int) (
                    $sales?->total_transactions ?? 0
                ),
                'gross_sales' => $grossSales,
                'total_returns' => $totalReturns,
                'net_sales' => $grossSales - $totalReturns,
            ];
        });
    }
}
