<?php

namespace App\Services\Reports;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class InventoryReportService
{
    /**
     * Build the base inventory query for a specific store.
     *
     * Active products without a stock record are included
     * and treated as having zero stock.
     */
    private function inventoryQuery(int $storeId): Builder
    {
        return Product::query()
            ->leftJoin('inventory_stocks', function ($join) use ($storeId) {
                $join->on('inventory_stocks.product_id', '=', 'products.id')
                    ->where('inventory_stocks.store_id', '=', $storeId);
            })
            ->where('products.is_active', true);
    }

    /**
     * Get the inventory summary for all active products
     * in the selected store.
     *
     * Summary is independent of table filters.
     */
    public function summary(
        int $storeId,
        float $threshold = 5
    ): object {
        return $this->inventoryQuery($storeId)
            ->selectRaw('COUNT(products.id) AS total_products')
            ->selectRaw(
                'COALESCE(SUM(
                    CASE
                        WHEN COALESCE(inventory_stocks.quantity, 0)
                            > CAST(? AS DECIMAL(14, 3))
                        THEN 1 ELSE 0
                    END
                ), 0) AS healthy_stock_products',
                [$threshold]
            )
            ->selectRaw(
                'COALESCE(SUM(
                    CASE
                        WHEN COALESCE(inventory_stocks.quantity, 0) > 0
                        AND COALESCE(inventory_stocks.quantity, 0)
                            <= CAST(? AS DECIMAL(14, 3))
                        THEN 1 ELSE 0
                    END
                ), 0) AS low_stock_products',
                [$threshold]
            )
            ->selectRaw(
                'COALESCE(SUM(
                    CASE
                        WHEN COALESCE(inventory_stocks.quantity, 0) <= 0
                        THEN 1 ELSE 0
                    END
                ), 0) AS out_of_stock_products'
            )
            ->selectRaw(
                'COALESCE(SUM(
                    COALESCE(inventory_stocks.quantity, 0)
                    * COALESCE(inventory_stocks.average_cost, 0)
                ), 0) AS total_inventory_value'
            )
            ->toBase()
            ->first();
    }

    /**
     * Get paginated inventory report products.
     *
     * Products are ordered by stock priority:
     * out of stock, low stock, then healthy stock.
     */
    public function products(
        int $storeId,
        float $threshold = 5,
        string $search = '',
        ?int $categoryId = null,
        string $status = '',
        int $perPage = 10
    ): LengthAwarePaginator {
        $search = trim($search);

        return $this->inventoryQuery($storeId)
            ->select('products.*')
            ->selectRaw(
                'COALESCE(inventory_stocks.quantity, 0) AS stock_quantity'
            )
            ->selectRaw(
                'COALESCE(inventory_stocks.average_cost, 0) AS stock_average_cost'
            )
            ->selectRaw(
                'COALESCE(inventory_stocks.quantity, 0)
                * COALESCE(inventory_stocks.average_cost, 0)
                AS inventory_value'
            )
            ->selectRaw(
                'CASE
                    WHEN COALESCE(inventory_stocks.quantity, 0) <= 0
                        THEN ?
                    WHEN COALESCE(inventory_stocks.quantity, 0)
                        <= CAST(? AS DECIMAL(14, 3))
                        THEN ?
                    ELSE ?
                END AS stock_status',
                ['out_of_stock', $threshold, 'low_stock', 'healthy_stock']
            )
            ->with(['category', 'unit'])
            ->when(
                $search !== '',
                function (Builder $query) use ($search) {
                    $query->where(function (Builder $query) use ($search) {
                        $query->where('products.name', 'like', '%'.$search.'%')
                            ->orWhere('products.sku', 'like', '%'.$search.'%')
                            ->orWhere('products.barcode', 'like', '%'.$search.'%');
                    });
                }
            )
            ->when(
                $categoryId !== null,
                fn (Builder $query) => $query->where(
                    'products.category_id',
                    $categoryId
                )
            )
            ->when(
                $status === 'out_of_stock',
                fn (Builder $query) => $query->whereRaw(
                    'COALESCE(inventory_stocks.quantity, 0) <= 0'
                )
            )
            ->when(
                $status === 'low_stock',
                fn (Builder $query) => $query
                    ->whereRaw('COALESCE(inventory_stocks.quantity, 0) > 0')
                    ->whereRaw(
                        'COALESCE(inventory_stocks.quantity, 0)
                        <= CAST(? AS DECIMAL(14, 3))',
                        [$threshold]
                    )
            )
            ->when(
                $status === 'healthy_stock',
                fn (Builder $query) => $query->whereRaw(
                    'COALESCE(inventory_stocks.quantity, 0)
                    > CAST(? AS DECIMAL(14, 3))',
                    [$threshold]
                )
            )
            ->orderByRaw(
                'CASE
                    WHEN COALESCE(inventory_stocks.quantity, 0) <= 0 THEN 0
                    WHEN COALESCE(inventory_stocks.quantity, 0)
                        <= CAST(? AS DECIMAL(14, 3)) THEN 1
                    ELSE 2
                END',
                [$threshold]
            )
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->paginate($perPage);
    }
}
