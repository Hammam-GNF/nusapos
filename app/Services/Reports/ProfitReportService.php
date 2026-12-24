<?php

namespace App\Services\Reports;

use App\Models\Expense;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use Illuminate\Database\Eloquent\Builder;

class ProfitReportService
{
    /**
     * Generate an estimated operating profit report.
     *
     * Dates must be validated by the calling component.
     */
    public function generate(
        int $storeId,
        string $dateFrom,
        string $dateTo,
    ): array {
        $sales = Sale::query()
            ->where('store_id', $storeId)
            ->whereIn('status', [
                Sale::STATUS_COMPLETED,
                Sale::STATUS_PARTIALLY_RETURNED,
                Sale::STATUS_RETURNED,
            ])
            ->whereDate('transaction_date', '>=', $dateFrom)
            ->whereDate('transaction_date', '<=', $dateTo);

        $salesSummary = (clone $sales)
            ->selectRaw(
                'COALESCE(SUM(total_amount - tax_amount), 0) as revenue'
            )
            ->first();

        $salesRevenue = (int) $salesSummary->revenue;

        $salesCost = 0;

        $items = \App\Models\SaleItem::query()
            ->whereHas('sale', function (Builder $query) use (
                $storeId,
                $dateFrom,
                $dateTo,
            ): void {
                $query
                    ->where('store_id', $storeId)
                    ->whereIn('status', [
                        Sale::STATUS_COMPLETED,
                        Sale::STATUS_PARTIALLY_RETURNED,
                        Sale::STATUS_RETURNED,
                    ])
                    ->whereDate('transaction_date', '>=', $dateFrom)
                    ->whereDate('transaction_date', '<=', $dateTo);
            })
            ->select(['id', 'quantity', 'unit_cost'])
            ->lazyById();

        foreach ($items as $item) {
            $salesCost += $this->calculateCost(
                $item->quantity,
                $item->unit_cost
            );
        }

        [$returnRevenue, $recoveredCost] = $this->returnTotals(
            $storeId,
            $dateFrom,
            $dateTo
        );

        $expenses = (int) Expense::query()
            ->where('store_id', $storeId)
            ->whereDate('expense_date', '>=', $dateFrom)
            ->whereDate('expense_date', '<=', $dateTo)
            ->sum('amount');

        $netRevenue = $salesRevenue - $returnRevenue;
        $netCost = $salesCost - $recoveredCost;
        $grossProfit = $netRevenue - $netCost;

        return [
            'sales_revenue' => $salesRevenue,
            'return_revenue' => $returnRevenue,
            'net_revenue' => $netRevenue,
            'sales_cost' => $salesCost,
            'recovered_cost' => $recoveredCost,
            'net_cost' => $netCost,
            'gross_profit' => $grossProfit,
            'total_expenses' => $expenses,
            'operating_profit' => $grossProfit - $expenses,
        ];
    }

    /**
     * Calculate returns using their original sale snapshots.
     *
     * Earlier returns are included in the allocation calculation,
     * but only returns inside the requested period affect totals.
     *
     * @return array{0: int, 1: int}
     */
    private function returnTotals(
        int $storeId,
        string $dateFrom,
        string $dateTo,
    ): array {
        $returns = SalesReturn::query()
            ->where('status', SalesReturn::STATUS_COMPLETED)
            ->whereDate('return_date', '<=', $dateTo)
            ->whereHas('sale', function (Builder $query) use (
                $storeId
            ): void {
                $query
                    ->where('store_id', $storeId)
                    ->whereIn('status', [
                        Sale::STATUS_COMPLETED,
                        Sale::STATUS_PARTIALLY_RETURNED,
                        Sale::STATUS_RETURNED,
                    ]);
            })
            ->with(['sale', 'items.saleItem'])
            ->orderBy('sale_id')
            ->orderBy('return_date')
            ->orderBy('id')
            ->get();

        $returnRevenue = 0;
        $recoveredCost = 0;

        $cumulativeRefund = [];
        $cumulativeRestock = [];

        foreach ($returns as $return) {
            $sale = $return->sale;
            $saleId = $sale->id;

            $inPeriod = $return->return_date->toDateString() >= $dateFrom;

            $previousRefund = $cumulativeRefund[$saleId] ?? 0;
            $currentRefund = $previousRefund + $return->total_amount;

            $cumulativeRefund[$saleId] = $currentRefund;

            $originalRevenue = $sale->total_amount - $sale->tax_amount;

            $previousRevenue = $this->allocateRevenue(
                $previousRefund,
                $originalRevenue,
                $sale->total_amount
            );

            $currentRevenue = $this->allocateRevenue(
                $currentRefund,
                $originalRevenue,
                $sale->total_amount
            );

            if ($inPeriod) {
                $returnRevenue += $currentRevenue - $previousRevenue;
            }

            foreach ($return->items as $item) {
                if ($item->stock_disposition !==
                    SalesReturnItem::DISPOSITION_RESTOCK) {
                    continue;
                }

                $saleItem = $item->saleItem;
                $saleItemId = $saleItem->id;

                $previousQuantity = $cumulativeRestock[$saleItemId] ?? '0';
                $currentQuantity = bcadd(
                    $previousQuantity,
                    $item->quantity,
                    3
                );

                $cumulativeRestock[$saleItemId] = $currentQuantity;

                $previousCost = $this->calculateCost(
                    $previousQuantity,
                    $saleItem->unit_cost
                );

                $currentCost = $this->calculateCost(
                    $currentQuantity,
                    $saleItem->unit_cost
                );

                if ($inPeriod) {
                    $recoveredCost += $currentCost - $previousCost;
                }
            }
        }

        return [$returnRevenue, $recoveredCost];
    }

    /**
     * Round quantity multiplied by unit cost to whole Rupiah.
     */
    private function calculateCost(
        string $quantity,
        int $unitCost,
    ): int {
        $cost = bcmul($quantity, (string) $unitCost, 3);

        return (int) bcadd($cost, '0.5', 0);
    }

    /**
     * Allocate the revenue portion of a cumulative refund,
     * excluding the original sale's tax.
     */
    private function allocateRevenue(
        int $refund,
        int $revenue,
        int $total,
    ): int {
        if ($total <= 0) {
            return 0;
        }

        $numerator = bcmul((string) $refund, (string) $revenue, 0);

        // Integer half-up rounding of numerator / total.
        $roundedNumerator = bcadd(
            bcmul($numerator, '2', 0),
            (string) $total,
            0
        );

        $denominator = bcmul((string) $total, '2', 0);

        return (int) bcdiv($roundedNumerator, $denominator, 0);
    }
}
