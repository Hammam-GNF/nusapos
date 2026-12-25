<?php

namespace App\Services\Sales;

use App\Models\CashierShift;
use App\Models\InventoryStock;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleCheckoutService
{
    public function checkout(
        User $user,
        int $saleId,
        int $paymentMethodId,
        ?int $receivedAmount = null,
        ?string $referenceNumber = null,
    ): Sale {
        return DB::transaction(function () use (
            $user,
            $saleId,
            $paymentMethodId,
            $receivedAmount,
            $referenceNumber,
        ): Sale {

            /*
             * 1. Lock the user and validate the active store.
             */
            $lockedUser = User::query()
                ->lockForUpdate()
                ->find($user->id);

            if (! $lockedUser) {
                throw ValidationException::withMessages([
                    'store' => 'User not found.',
                ]);
            }

            $store = $lockedUser->store()
                ->lockForUpdate()
                ->first();

            if (! $store || ! $store->is_active) {
                throw ValidationException::withMessages([
                    'store' => 'The user does not have an active store.',
                ]);
            }

            /*
             * Validate and lock the cashier's active shift.
             */
            $shift = CashierShift::query()
                ->where('user_id', $lockedUser->id)
                ->where('store_id', $store->id)
                ->where('status', CashierShift::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if (! $shift) {
                throw ValidationException::withMessages([
                    'shift' => 'Open a cashier shift before checking out.',
                ]);
            }

            /*
             * 2. Lock the sale and validate ownership.
             */
            $sale = Sale::query()
                ->whereKey($saleId)
                ->where('store_id', $store->id)
                ->where('user_id', $lockedUser->id)
                ->lockForUpdate()
                ->first();

            if (! $sale || $sale->status !== Sale::STATUS_DRAFT) {
                throw ValidationException::withMessages([
                    'sale' => 'The sale was not found or has already been processed.',
                ]);
            }

            /*
             * 3. Retrieve sale items in a consistent order.
             */
            $items = $sale->items()
                ->orderBy('product_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'sale' => 'Keranjang masih kosong.',
                ]);
            }

            /*
             * 4. Pastikan draft belum memiliki pembayaran.
             */
            if ($sale->payments()->exists()) {
                throw ValidationException::withMessages([
                    'sale' => 'The sale already has a payment.',
                ]);
            }

            /*
             * 5. Lock all products by ID.
             */
            $productIds = $items
                ->pluck('product_id')
                ->unique()
                ->sort()
                ->values();

            $products = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /*
             * 6. Validate that all products are still active.
             */
            foreach ($productIds as $productId) {
                $product = $products->get($productId);

                if (! $product || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'product' => 'One or more products are no longer active.',
                    ]);
                }
            }

            /*
             * 7. Lock inventory stock by product_id.
             */
            $stocks = InventoryStock::query()
                ->where('store_id', $store->id)
                ->whereIn('product_id', $productIds)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            /*
             * 8. Validate stock availability and calculate subtotals.
             */
            $subtotal = 0;

            foreach ($items as $item) {
                $stock = $stocks->get($item->product_id);

                if (
                    ! $stock
                    || bccomp(
                        (string) $stock->quantity,
                        (string) $item->quantity,
                        3,
                    ) < 0
                ) {
                    throw ValidationException::withMessages([
                        'quantity' => "Insufficient stock for product {$item->product_name}.",
                    ]);
                }

                $quantityMilli = bcmul(
                    (string) $item->quantity,
                    '1000',
                    0,
                );

                $amountMilli = bcmul(
                    (string) $item->unit_price,
                    $quantityMilli,
                    0,
                );

                $lineSubtotal = (int) bcdiv(
                    bcadd($amountMilli, '500', 0),
                    '1000',
                    0,
                );

                $item->update([
                    'subtotal' => $lineSubtotal,
                    'unit_cost' => $stock->average_cost,
                ]);

                $subtotal += $lineSubtotal;
            }

            /*
             * 9. Recalculate the sale total.
             */
            $discountAmount = min(
                (int) $sale->discount_amount,
                $subtotal,
            );

            $taxAmount = (int) $sale->tax_amount;

            $totalAmount = $subtotal
                - $discountAmount
                + $taxAmount;

            if ($totalAmount < 0) {
                throw ValidationException::withMessages([
                    'sale' => 'The sale total is invalid.',
                ]);
            }

            $sale->update([
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
            ]);

            /*
            * 10. Validate the payment method.
            */
            $paymentMethod = PaymentMethod::query()
                ->whereKey($paymentMethodId)
                ->lockForUpdate()
                ->first();

            if (! $paymentMethod) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Payment method not found.',
                ]);
            }

            if (! $paymentMethod->is_active) {
                throw ValidationException::withMessages([
                    'payment_method' => 'The payment method is inactive.',
                ]);
            }

            /*
            * 11. Prepare payment data based on the payment method.
            */
            $isCash = $paymentMethod->code === 'cash';

            if ($isCash) {
                if ($receivedAmount === null || $receivedAmount < 0) {
                    throw ValidationException::withMessages([
                        'received_amount' => 'The received amount must be a valid value.',
                    ]);
                }

                if ($receivedAmount < $totalAmount) {
                    throw ValidationException::withMessages([
                        'received_amount' => 'The received amount must not be less than the sale total.',
                    ]);
                }

                $paymentReceivedAmount = $receivedAmount;
                $changeAmount = $receivedAmount - $totalAmount;
                $paymentReferenceNumber = null;
            } else {
                $referenceNumber = trim($referenceNumber ?? '');

                if ($referenceNumber === '') {
                    throw ValidationException::withMessages([
                        'reference_number' => 'The reference number is required.',
                    ]);
                }

                if (mb_strlen($referenceNumber) > 150) {
                    throw ValidationException::withMessages([
                        'reference_number' => 'The reference number must not exceed 150 characters.',
                    ]);
                }

                $paymentReceivedAmount = null;
                $changeAmount = 0;
                $paymentReferenceNumber = $referenceNumber;
            }

            /*
            * 12. Create a single payment for the sale.
            */
            $sale->payments()->create([
                'payment_method_id' => $paymentMethod->id,
                'amount' => $totalAmount,
                'received_amount' => $paymentReceivedAmount,
                'change_amount' => $changeAmount,
                'reference_number' => $paymentReferenceNumber,
                'status' => Payment::STATUS_PAID,
                'paid_at' => now(),
            ]);

            /*
             * 13. Deduct stock and record the stock movement.
             */
            foreach ($items as $item) {
                $stock = $stocks->get($item->product_id);

                $stockBefore = (string) $stock->quantity;

                $stockAfter = bcsub(
                    $stockBefore,
                    (string) $item->quantity,
                    3,
                );

                $stock->update([
                    'quantity' => $stockAfter,
                ]);

                StockMovement::create([
                    'store_id' => $store->id,
                    'product_id' => $item->product_id,
                    'user_id' => $lockedUser->id,
                    'movement_type' => 'sale_out',
                    'quantity' => $item->quantity,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                    'notes' => 'Sale ' . $sale->invoice_number,
                ]);
            }

            /*
            * 14. Complete the sale.
            */
            $sale->update([
                'cashier_shift_id' => $shift->id,
                'status' => Sale::STATUS_COMPLETED,
                'completed_at' => now(),
            ]);

            return $sale->fresh([
                'store',
                'user',
                'cashierShift',
                'items',
                'payments.paymentMethod',
            ]);
        }, 3);
    }
}
