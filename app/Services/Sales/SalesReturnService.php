<?php

namespace App\Services\Sales;

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SalesReturnService
{
    private const MAX_STOCK_QUANTITY = '99999999999.999';

    public function process(
        Sale $sale,
        User $user,
        string $reason,
        array $items,
    ): SalesReturn {
        Validator::make([
            'reason' => $reason,
            'items' => $items,
        ], [
            'reason' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => [
                'required',
                'integer',
                'distinct',
            ],
            'items.*.quantity' => [
                'required',
                'regex:/^\d{1,11}(\.\d{1,3})?$/',
            ],
            'items.*.stock_disposition' => [
                'required',
                Rule::in([
                    SalesReturnItem::DISPOSITION_RESTOCK,
                    SalesReturnItem::DISPOSITION_DAMAGED,
                ]),
            ],
        ])->validate();

        return DB::transaction(function () use (
            $sale,
            $user,
            $reason,
            $items,
        ): SalesReturn {
            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            Gate::forUser($lockedUser)
                ->authorize('process-sales-return');

            $store = Store::query()
                ->lockForUpdate()
                ->findOrFail($lockedUser->store_id);

            abort_unless($store->is_active, 403);

            $lockedSale = Sale::query()
                ->where('store_id', $store->id)
                ->lockForUpdate()
                ->findOrFail($sale->id);

            if (! in_array($lockedSale->status, [
                Sale::STATUS_COMPLETED,
                Sale::STATUS_PARTIALLY_RETURNED,
            ], true)) {
                throw ValidationException::withMessages([
                    'sale' => 'This sale cannot be returned.',
                ]);
            }

            $saleItems = $lockedSale->items()
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $previousReturns = $lockedSale->salesReturns()
                ->where('status', SalesReturn::STATUS_COMPLETED)
                ->with('items')
                ->get();

            $previousItems = $previousReturns
                ->flatMap(fn ($return) => $return->items)
                ->groupBy('sale_item_id');

            $preparedItems = [];

            foreach ($items as $index => $input) {
                $saleItem = $saleItems->get(
                    (int) $input['sale_item_id']
                );

                if ($saleItem === null) {
                    throw ValidationException::withMessages([
                        "items.$index.sale_item_id" =>
                            'The selected item does not belong to this sale.',
                    ]);
                }

                $quantity = (string) $input['quantity'];

                if (bccomp($quantity, '0', 3) <= 0) {
                    throw ValidationException::withMessages([
                        "items.$index.quantity" =>
                            'Return quantity must be greater than zero.',
                    ]);
                }

                $returnedQuantity = '0.000';
                $returnedSubtotal = '0';

                foreach ($previousItems->get($saleItem->id, collect()) as $previousItem) {
                    $returnedQuantity = bcadd(
                        $returnedQuantity,
                        (string) $previousItem->quantity,
                        3
                    );

                    $returnedSubtotal = bcadd(
                        $returnedSubtotal,
                        (string) $previousItem->subtotal,
                        0
                    );
                }

                $newReturnedQuantity = bcadd(
                    $returnedQuantity,
                    $quantity,
                    3
                );

                if (bccomp(
                    $newReturnedQuantity,
                    (string) $saleItem->quantity,
                    3
                ) > 0) {
                    throw ValidationException::withMessages([
                        "items.$index.quantity" =>
                            'Return quantity exceeds the remaining quantity.',
                    ]);
                }

                // Allocate the original line subtotal cumulatively.
                // This preserves rounding across multiple partial returns.
                $cumulativeSubtotal = $this->roundRatio(
                    bcmul(
                        (string) $saleItem->subtotal,
                        $newReturnedQuantity,
                        3
                    ),
                    (string) $saleItem->quantity
                );

                $subtotal = bcsub(
                    $cumulativeSubtotal,
                    $returnedSubtotal,
                    0
                );

                $preparedItems[] = [
                    'sale_item' => $saleItem,
                    'quantity' => $quantity,
                    'subtotal' => $subtotal,
                    'stock_disposition' => $input['stock_disposition'],
                ];
            }

            // Determine the cumulative returned subtotal and whether
            // every original sale item has been fully returned.
            $newItemsById = collect($preparedItems)
                ->keyBy(fn ($item) => $item['sale_item']->id);

            $cumulativeReturnedSubtotal = '0';
            $fullyReturned = true;

            foreach ($saleItems as $saleItem) {
                $returnedQuantity = '0.000';

                foreach ($previousItems->get($saleItem->id, collect()) as $previousItem) {
                    $returnedQuantity = bcadd(
                        $returnedQuantity,
                        (string) $previousItem->quantity,
                        3
                    );

                    $cumulativeReturnedSubtotal = bcadd(
                        $cumulativeReturnedSubtotal,
                        (string) $previousItem->subtotal,
                        0
                    );
                }

                $newItem = $newItemsById->get($saleItem->id);

                if ($newItem !== null) {
                    $returnedQuantity = bcadd(
                        $returnedQuantity,
                        $newItem['quantity'],
                        3
                    );

                    $cumulativeReturnedSubtotal = bcadd(
                        $cumulativeReturnedSubtotal,
                        $newItem['subtotal'],
                        0
                    );
                }

                if (bccomp(
                    $returnedQuantity,
                    (string) $saleItem->quantity,
                    3
                ) < 0) {
                    $fullyReturned = false;
                }
            }

            $previousTotal = '0';

            foreach ($previousReturns as $previousReturn) {
                $previousTotal = bcadd(
                    $previousTotal,
                    (string) $previousReturn->total_amount,
                    0
                );
            }

            // Allocate the original final amount proportionally.
            // A full return must equal the original sale total.
            if ($fullyReturned) {
                $cumulativeReturnTotal = (string) $lockedSale->total_amount;
            } elseif (bccomp((string) $lockedSale->subtotal, '0', 0) > 0) {
                $cumulativeReturnTotal = $this->roundRatio(
                    bcmul(
                        $cumulativeReturnedSubtotal,
                        (string) $lockedSale->total_amount,
                        0
                    ),
                    (string) $lockedSale->subtotal
                );
            } else {
                $cumulativeReturnTotal = '0';
            }

            $returnTotal = bcsub(
                $cumulativeReturnTotal,
                $previousTotal,
                0
            );

            if (
                bccomp($returnTotal, '0', 0) < 0
                || bccomp(
                    $cumulativeReturnTotal,
                    (string) $lockedSale->total_amount,
                    0
                ) > 0
            ) {
                throw new RuntimeException(
                    'The calculated return amount is inconsistent with the original sale.'
                );
            }

            $salesReturn = SalesReturn::query()->create([
                'sale_id' => $lockedSale->id,
                'user_id' => $lockedUser->id,
                'return_number' => 'RET-'.now()->format('Ymd').'-'.Str::ulid(),
                'return_date' => now(),
                'reason' => trim($reason),
                'total_amount' => $returnTotal,
                'status' => SalesReturn::STATUS_COMPLETED,
            ]);

            foreach ($preparedItems as $item) {
                $saleItem = $item['sale_item'];

                $salesReturn->items()->create([
                    'sale_item_id' => $saleItem->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $saleItem->unit_price,
                    'subtotal' => $item['subtotal'],
                    'stock_disposition' => $item['stock_disposition'],
                ]);
            }

            $this->processRestock(
                $salesReturn,
                $lockedUser,
                $store->id,
                $preparedItems
            );

            $lockedSale->update([
                'status' => $fullyReturned
                    ? Sale::STATUS_RETURNED
                    : Sale::STATUS_PARTIALLY_RETURNED,
            ]);

            return $salesReturn->load('items');
        }, 3);
    }

    /**
     * Round a non-negative ratio to the nearest whole Rupiah.
     */
    private function roundRatio(
        string $numerator,
        string $denominator,
    ): string {
        if (bccomp($denominator, '0', 3) <= 0) {
            throw new RuntimeException(
                'The allocation denominator must be greater than zero.'
            );
        }

        $result = bcdiv($numerator, $denominator, 20);

        return bcdiv(
            bcadd($result, '0.5', 20),
            '1',
            0
        );
    }

    /**
     * Restock only items marked as restock.
     */
    private function processRestock(
        SalesReturn $salesReturn,
        User $user,
        int $storeId,
        array $items,
    ): void {
        $grouped = collect($items)
            ->filter(fn ($item) =>
                $item['stock_disposition'] === SalesReturnItem::DISPOSITION_RESTOCK
            )
            ->groupBy(fn ($item) => $item['sale_item']->product_id)
            ->sortKeys();

        if ($grouped->isEmpty()) {
            return;
        }

        $productIds = $grouped->keys()->sort()->values();

        $products = Product::query()
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($products->count() !== $productIds->count()) {
            throw new RuntimeException(
                'One or more returned products no longer exist.'
            );
        }

        $stocks = InventoryStock::query()
            ->where('store_id', $storeId)
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_id');

        foreach ($grouped as $productId => $productItems) {
            $incomingQuantity = '0.000';
            $incomingValue = '0.000';

            foreach ($productItems as $item) {
                $quantity = $item['quantity'];
                $unitCost = (string) $item['sale_item']->unit_cost;

                if (bccomp($unitCost, '0', 0) < 0) {
                    throw new RuntimeException(
                        'Historical unit cost cannot be negative.'
                    );
                }

                $incomingQuantity = bcadd(
                    $incomingQuantity,
                    $quantity,
                    3
                );

                $incomingValue = bcadd(
                    $incomingValue,
                    bcmul($quantity, $unitCost, 3),
                    3
                );
            }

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

            $stockAfter = bcadd(
                $stockBefore,
                $incomingQuantity,
                3
            );

            if (bccomp($stockAfter, self::MAX_STOCK_QUANTITY, 3) > 0) {
                throw new RuntimeException(
                    'The resulting inventory quantity exceeds the maximum supported value.'
                );
            }

            $stockValue = bcmul(
                $stockBefore,
                (string) $stock->average_cost,
                3
            );

            $totalValue = bcadd(
                $stockValue,
                $incomingValue,
                3
            );

            $newAverageCost = $this->roundRatio(
                $totalValue,
                $stockAfter
            );

            $stock->update([
                'quantity' => $stockAfter,
                'average_cost' => $newAverageCost,
            ]);

            StockMovement::query()->create([
                'store_id' => $storeId,
                'product_id' => $productId,
                'user_id' => $user->id,
                'movement_type' => 'sales_return_in',
                'quantity' => $incomingQuantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'reference_type' => SalesReturn::class,
                'reference_id' => $salesReturn->id,
                'notes' => null,
            ]);
        }
    }
}
