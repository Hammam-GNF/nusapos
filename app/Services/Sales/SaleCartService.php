<?php

namespace App\Services\Sales;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaleCartService
{
    /**
     * Ensure the user has an active cashier shift.
     */
    private function assertActiveShift(User $user, int $storeId): void
    {
        Gate::forUser($user)->authorize('access-pos');

        $shift = CashierShift::query()
            ->where('user_id', $user->id)
            ->where('store_id', $storeId)
            ->where('status', CashierShift::STATUS_OPEN)
            ->lockForUpdate()
            ->first();

        if ($shift === null) {
            throw ValidationException::withMessages([
                'shift' => 'Buka shift kasir terlebih dahulu sebelum mengubah transaksi.',
            ]);
        }
    }

    /**
     * Get the existing active draft or create a new one
     * for the authenticated user's active store.
     */
    public function getOrCreateDraft(User $user): Sale
    {
        return DB::transaction(function () use ($user) {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $storeIsActive = $lockedUser->store_id !== null
                && Store::query()
                    ->whereKey($lockedUser->store_id)
                    ->where('is_active', true)
                    ->exists();

            if (! $storeIsActive) {
                throw ValidationException::withMessages([
                    'store' => 'You must be assigned to an active store to use POS.',
                ]);
            }

            $draft = Sale::query()
                ->where('store_id', $lockedUser->store_id)
                ->where('user_id', $lockedUser->id)
                ->where('status', Sale::STATUS_DRAFT)
                ->lockForUpdate()
                ->first();

            if ($draft !== null) {
                return $draft;
            }

            return Sale::query()->create([
                'store_id' => $lockedUser->store_id,
                'user_id' => $lockedUser->id,
                'invoice_number' => 'INV-'
                    .now()->format('Ymd')
                    .'-'
                    .strtoupper((string) Str::ulid()),
                'transaction_date' => now(),
                'status' => Sale::STATUS_DRAFT,
                'subtotal' => 0,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'total_amount' => 0,
            ]);
        }, 3);
    }

    /**
     * Add a product to the user's active draft.
     * When quantity is omitted, add one unit or the remaining stock
     * when available stock is less than one unit.
     * Existing product items will have their quantities increased.
     */
    public function addItem(
        User $user,
        int $productId,
        ?string $quantity = null
    ): SaleItem {
        $normalizedQuantity = $quantity !== null
            ? $this->normalizeQuantity($quantity)
            : null;

        return DB::transaction(function () use (
            $user,
            $productId,
            $normalizedQuantity
        ) {
            $draft = $this->getOrCreateDraft($user);

            $this->assertActiveShift($user, $draft->store_id);

            $sale = Sale::query()
                ->whereKey($draft->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($sale->status !== Sale::STATUS_DRAFT) {
                throw ValidationException::withMessages([
                    'sale' => 'Only draft transactions can be modified.',
                ]);
            }

            // Lock product before inventory stock.
            $product = Product::query()
                ->whereKey($productId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($product === null) {
                throw ValidationException::withMessages([
                    'product' => 'The selected product is unavailable or inactive.',
                ]);
            }

            $stock = InventoryStock::query()
                ->where('store_id', $sale->store_id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if ($stock === null) {
                throw ValidationException::withMessages([
                    'quantity' => 'The selected product has no inventory record in this store.',
                ]);
            }

            $item = SaleItem::query()
                ->where('sale_id', $sale->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            $currentQuantity = $item !== null
                ? (string) $item->quantity
                : '0.000';

            if ($normalizedQuantity === null) {
                $remainingStock = bcsub(
                    (string) $stock->quantity,
                    $currentQuantity,
                    3
                );

                if (bccomp($remainingStock, '0', 3) <= 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'No additional stock is available for this product.',
                    ]);
                }

                $normalizedQuantity = bccomp(
                    $remainingStock,
                    '1.000',
                    3
                ) < 0
                    ? $remainingStock
                    : '1.000';
            }

            $newQuantity = bcadd(
                $currentQuantity,
                $normalizedQuantity,
                3
            );

            if (bccomp(
                (string) $stock->quantity,
                $newQuantity,
                3
            ) < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'The requested quantity exceeds available stock.',
                ]);
            }

            $unitPrice = (int) $product->selling_price;

            $lineSubtotal = $this->calculateLineSubtotal(
                $unitPrice,
                $newQuantity
            );

            if ($item === null) {
                $item = $sale->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'quantity' => $newQuantity,
                    'unit_price' => $unitPrice,
                    'unit_cost' => (int) $stock->average_cost,
                    'discount_amount' => 0,
                    'subtotal' => $lineSubtotal,
                ]);
            } else {
                $item->update([
                    'quantity' => $newQuantity,
                    'subtotal' => $lineSubtotal,
                ]);
            }

            $this->recalculateTotals($sale);

            return $item->refresh();
        }, 3);
    }

    /**
     * Update the quantity of an existing cart item.
     */
    public function updateItem(
        User $user,
        int $itemId,
        string $quantity
    ): SaleItem {
        $normalizedQuantity = $this->normalizeQuantity($quantity);

        return DB::transaction(function () use (
            $user,
            $itemId,
            $normalizedQuantity
        ) {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $storeIsActive = $lockedUser->store_id !== null
                && Store::query()
                    ->whereKey($lockedUser->store_id)
                    ->where('is_active', true)
                    ->exists();

            if (! $storeIsActive) {
                throw ValidationException::withMessages([
                    'store' => 'You must be assigned to an active store to use POS.',
                ]);
            }

            $this->assertActiveShift(
                $lockedUser,
                $lockedUser->store_id
            );

            $sale = Sale::query()
                ->where('store_id', $lockedUser->store_id)
                ->where('user_id', $lockedUser->id)
                ->where('status', Sale::STATUS_DRAFT)
                ->whereHas('items', function ($query) use ($itemId) {
                    $query->whereKey($itemId);
                })
                ->lockForUpdate()
                ->first();

            if ($sale === null) {
                throw ValidationException::withMessages([
                    'item' => 'The selected cart item is unavailable.',
                ]);
            }

            $item = SaleItem::query()
                ->where('sale_id', $sale->id)
                ->whereKey($itemId)
                ->lockForUpdate()
                ->first();

            if ($item === null) {
                throw ValidationException::withMessages([
                    'item' => 'The selected cart item is unavailable.',
                ]);
            }

            // Lock product and ensure it is still active.
            $product = Product::query()
                ->whereKey($item->product_id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($product === null) {
                throw ValidationException::withMessages([
                    'product' => 'The selected product is unavailable or inactive.',
                ]);
            }

            $stock = InventoryStock::query()
                ->where('store_id', $sale->store_id)
                ->where('product_id', $item->product_id)
                ->lockForUpdate()
                ->first();

            if ($stock === null) {
                throw ValidationException::withMessages([
                    'quantity' => 'The selected product has no inventory record in this store.',
                ]);
            }

            if (bccomp(
                (string) $stock->quantity,
                $normalizedQuantity,
                3
            ) < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'The requested quantity exceeds available stock.',
                ]);
            }

            $item->update([
                'quantity' => $normalizedQuantity,
                'subtotal' => $this->calculateLineSubtotal(
                    (int) $item->unit_price,
                    $normalizedQuantity
                ),
            ]);

            $this->recalculateTotals($sale);

            return $item->refresh();
        }, 3);
    }

    /**
     * Remove an existing item from the user's active draft.
     */
    public function removeItem(User $user, int $itemId): void
    {
        DB::transaction(function () use ($user, $itemId) {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $storeIsActive = $lockedUser->store_id !== null
                && Store::query()
                    ->whereKey($lockedUser->store_id)
                    ->where('is_active', true)
                    ->exists();

            if (! $storeIsActive) {
                throw ValidationException::withMessages([
                    'store' => 'You must be assigned to an active store to use POS.',
                ]);
            }

            $this->assertActiveShift(
                $lockedUser,
                $lockedUser->store_id
            );

            $sale = Sale::query()
                ->where('store_id', $lockedUser->store_id)
                ->where('user_id', $lockedUser->id)
                ->where('status', Sale::STATUS_DRAFT)
                ->whereHas('items', function ($query) use ($itemId) {
                    $query->whereKey($itemId);
                })
                ->lockForUpdate()
                ->first();

            if ($sale === null) {
                throw ValidationException::withMessages([
                    'item' => 'The selected cart item is unavailable.',
                ]);
            }

            $item = SaleItem::query()
                ->where('sale_id', $sale->id)
                ->whereKey($itemId)
                ->lockForUpdate()
                ->first();

            if ($item === null) {
                throw ValidationException::withMessages([
                    'item' => 'The selected cart item is unavailable.',
                ]);
            }

            $item->delete();

            $this->recalculateTotals($sale);
        }, 3);
    }

    /**
     * Update the nominal discount of the user's active draft.
     */
    public function updateDiscount(
        User $user,
        int $saleId,
        int $discountAmount
    ): Sale {
        if ($discountAmount < 0) {
            throw ValidationException::withMessages([
                'discount' => 'Discount cannot be negative.',
            ]);
        }

        return DB::transaction(function () use (
            $user,
            $saleId,
            $discountAmount
        ) {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $storeIsActive = $lockedUser->store_id !== null
                && Store::query()
                    ->whereKey($lockedUser->store_id)
                    ->where('is_active', true)
                    ->exists();

            if (! $storeIsActive) {
                throw ValidationException::withMessages([
                    'store' => 'You must be assigned to an active store to use POS.',
                ]);
            }

            $this->assertActiveShift(
                $lockedUser,
                $lockedUser->store_id
            );

            $sale = Sale::query()
                ->whereKey($saleId)
                ->where('store_id', $lockedUser->store_id)
                ->where('user_id', $lockedUser->id)
                ->where('status', Sale::STATUS_DRAFT)
                ->lockForUpdate()
                ->first();

            if ($sale === null) {
                throw ValidationException::withMessages([
                    'sale' => 'The selected draft transaction is unavailable.',
                ]);
            }

            if ($discountAmount > (int) $sale->subtotal) {
                throw ValidationException::withMessages([
                    'discount' => 'Discount cannot exceed the transaction subtotal.',
                ]);
            }

            $sale->update([
                'discount_amount' => $discountAmount,
            ]);

            $this->recalculateTotals($sale);

            return $sale->refresh();
        }, 3);
    }

    /**
     * Assign or remove a customer from the user's active draft.
     */
    public function setCustomer(
        User $user,
        int $saleId,
        ?int $customerId
    ): Sale {
        return DB::transaction(function () use (
            $user,
            $saleId,
            $customerId
        ) {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $storeIsActive = $lockedUser->store_id !== null
                && Store::query()
                    ->whereKey($lockedUser->store_id)
                    ->where('is_active', true)
                    ->exists();

            if (! $storeIsActive) {
                throw ValidationException::withMessages([
                    'store' => 'You must be assigned to an active store to use POS.',
                ]);
            }

            $this->assertActiveShift(
                $lockedUser,
                $lockedUser->store_id
            );

            $sale = Sale::query()
                ->whereKey($saleId)
                ->where('store_id', $lockedUser->store_id)
                ->where('user_id', $lockedUser->id)
                ->where('status', Sale::STATUS_DRAFT)
                ->lockForUpdate()
                ->first();

            if ($sale === null) {
                throw ValidationException::withMessages([
                    'sale' => 'The selected draft transaction is unavailable.',
                ]);
            }

            if ($customerId !== null) {
                $customer = Customer::query()
                    ->whereKey($customerId)
                    ->lockForUpdate()
                    ->first();

                if ($customer === null) {
                    throw ValidationException::withMessages([
                        'customer' => 'The selected customer is unavailable.',
                    ]);
                }
            }

            $sale->update([
                'customer_id' => $customerId,
            ]);

            return $sale->refresh();
        }, 3);
    }

    /**
     * Normalize and validate quantity with up to three decimal places.
     */
    private function normalizeQuantity(string $quantity): string
    {
        $quantity = trim(str_replace(',', '.', $quantity));

        if (! preg_match('/^\d{1,11}(?:\.\d{1,3})?$/D', $quantity)) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be a positive number with up to three decimal places.',
            ]);
        }

        if (bccomp($quantity, '0', 3) <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be greater than zero.',
            ]);
        }

        return bcadd($quantity, '0', 3);
    }

    /**
     * Calculate line subtotal and round half-up to whole Rupiah.
     */
    private function calculateLineSubtotal(
        int $unitPrice,
        string $quantity
    ): int {
        $quantityMilli = bcmul($quantity, '1000', 0);

        $amountMilli = bcmul(
            (string) $unitPrice,
            $quantityMilli,
            0
        );

        $roundedAmount = bcdiv(
            bcadd($amountMilli, '500', 0),
            '1000',
            0
        );

        return (int) $roundedAmount;
    }

    /**
     * Recalculate transaction totals from sale items.
     * Discount is capped at the latest subtotal.
     */
    private function recalculateTotals(Sale $sale): void
    {
        $subtotal = (int) $sale->items()->sum('subtotal');

        $discount = min(
            (int) $sale->discount_amount,
            $subtotal
        );

        $tax = (int) $sale->tax_amount;

        $sale->update([
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'total_amount' => $subtotal - $discount + $tax,
        ]);
    }
}
