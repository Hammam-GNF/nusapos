<?php

namespace App\Services\Inventory;

use App\Models\GoodsReceipt;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class GoodsReceiptInventoryService
{
    private const MAX_STOCK_QUANTITY = '99999999999.999';

    /**
     * Process a goods receipt and update inventory.
     *
     * This method must be called inside an existing database transaction.
     */
    public function process(GoodsReceipt $goodsReceipt): void
    {
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException(
                'Goods receipt inventory processing must run inside a database transaction.'
            );
        }

        $receipt = GoodsReceipt::query()
            ->lockForUpdate()
            ->findOrFail($goodsReceipt->id);

        // Idempotency: never process the same receipt twice.
        if ($receipt->inventory_processed_at !== null) {
            return;
        }

        $storeId = $receipt->purchase()->value('store_id');

        if ($storeId === null) {
            throw new RuntimeException(
                'The purchase associated with this goods receipt has no store.'
            );
        }

        $items = $receipt->items()
            ->with([
                'purchaseItem' => fn ($query) => $query
                    ->where('purchase_id', $receipt->purchase_id)
                    ->select([
                        'id',
                        'purchase_id',
                        'product_id',
                    ]),
            ])
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            throw new InvalidArgumentException(
                'Cannot process a goods receipt without items.'
            );
        }

        // Group receipt lines by product to avoid multiple stock updates
        // for the same product within one goods receipt.
        $groupedItems = $this->groupItemsByProduct($items);

        $productIds = $groupedItems->keys()
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values();

        // Lock products in deterministic order. This also serializes
        // concurrent creation of the first stock row for the same product.
        $products = Product::query()
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($products->count() !== $productIds->count()) {
            throw new RuntimeException(
                'One or more products referenced by this goods receipt no longer exist.'
            );
        }

        // Lock existing inventory rows for this store and products.
        $stocks = InventoryStock::query()
            ->where('store_id', $storeId)
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_id');

        foreach ($groupedItems as $productId => $group) {
            $stock = $stocks->get($productId);

            if ($stock === null) {
                $stock = InventoryStock::query()->create([
                    'store_id' => $storeId,
                    'product_id' => $productId,
                    'quantity' => '0.000',
                    'average_cost' => 0,
                ]);
            }

            $stockBefore = (string) $stock->quantity;
            $incomingQuantity = $group['quantity'];
            $stockAfter = bcadd($stockBefore, $incomingQuantity, 3);

            if (bccomp($stockAfter, self::MAX_STOCK_QUANTITY, 3) > 0) {
                throw new RuntimeException(
                    'The resulting inventory quantity exceeds the maximum supported value.'
                );
            }

            $newAverageCost = $this->calculateWeightedAverageCost(
                stockQuantity: $stockBefore,
                stockAverageCost: (string) $stock->average_cost,
                incomingValue: $group['value'],
                incomingQuantity: $incomingQuantity,
            );

            $stock->update([
                'quantity' => $stockAfter,
                'average_cost' => $newAverageCost,
            ]);

            StockMovement::query()->create([
                'store_id' => $storeId,
                'product_id' => $productId,
                'user_id' => $receipt->user_id,
                'movement_type' => 'purchase_in',
                'quantity' => $incomingQuantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'reference_type' => GoodsReceipt::class,
                'reference_id' => $receipt->id,
                'notes' => null,
            ]);
        }

        // Mark the receipt as processed only after all inventory changes.
        $receipt->forceFill([
            'inventory_processed_at' => now(),
        ])->save();
    }

    /**
     * Group receipt items by product and aggregate incoming quantity/value.
     */
    private function groupItemsByProduct(Collection $items): Collection
    {
        $grouped = collect();

        foreach ($items as $item) {
            $productId = $item->purchaseItem?->product_id;

            if ($productId === null) {
                throw new RuntimeException(
                    'A goods receipt item has no valid purchase item or product.'
                );
            }

            $quantity = (string) $item->quantity;
            $unitCost = (string) $item->unit_cost;

            if (bccomp($quantity, '0', 3) <= 0) {
                throw new InvalidArgumentException(
                    'Goods receipt item quantity must be greater than zero.'
                );
            }

            if (bccomp($unitCost, '0', 0) < 0) {
                throw new InvalidArgumentException(
                    'Goods receipt item unit cost cannot be negative.'
                );
            }

            $incomingValue = bcmul($quantity, $unitCost, 3);

            $current = $grouped->get($productId, [
                'quantity' => '0.000',
                'value' => '0.000',
            ]);

            $grouped->put($productId, [
                'quantity' => bcadd(
                    $current['quantity'],
                    $quantity,
                    3
                ),
                'value' => bcadd(
                    $current['value'],
                    $incomingValue,
                    3
                ),
            ]);
        }

        return $grouped->sortKeys();
    }

    /**
     * Calculate weighted average acquisition cost.
     *
     * Returns the nearest whole Rupiah using half-up rounding.
     */
    private function calculateWeightedAverageCost(
        string $stockQuantity,
        string $stockAverageCost,
        string $incomingValue,
        string $incomingQuantity,
    ): int {
        $stockValue = bcmul(
            $stockQuantity,
            $stockAverageCost,
            3
        );

        $totalValue = bcadd(
            $stockValue,
            $incomingValue,
            3
        );

        $totalQuantity = bcadd(
            $stockQuantity,
            $incomingQuantity,
            3
        );

        if (bccomp($totalQuantity, '0', 3) <= 0) {
            throw new InvalidArgumentException(
                'Total inventory quantity must be greater than zero.'
            );
        }

        // Keep sufficient precision before rounding to whole Rupiah.
        $average = bcdiv(
            $totalValue,
            $totalQuantity,
            20
        );

        // Half-up rounding to the nearest whole Rupiah.
        $rounded = bcadd($average, '0.5', 20);

        return (int) bcdiv($rounded, '1', 0);
    }
}
