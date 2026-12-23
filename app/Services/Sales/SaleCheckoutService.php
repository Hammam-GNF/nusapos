<?php

namespace App\Services\Sales;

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
        int $receivedAmount,
    ): Sale {
        return DB::transaction(function () use (
            $user,
            $saleId,
            $receivedAmount,
        ): Sale {
            if ($receivedAmount < 0) {
                throw ValidationException::withMessages([
                    'received_amount' => 'Jumlah uang yang diterima tidak valid.',
                ]);
            }

            /*
             * 1. Lock user dan validasi Store aktif.
             */
            $lockedUser = User::query()
                ->lockForUpdate()
                ->find($user->id);

            if (! $lockedUser) {
                throw ValidationException::withMessages([
                    'store' => 'Pengguna tidak ditemukan.',
                ]);
            }

            $store = $lockedUser->store()
                ->lockForUpdate()
                ->first();

            if (! $store || ! $store->is_active) {
                throw ValidationException::withMessages([
                    'store' => 'Pengguna tidak memiliki outlet aktif.',
                ]);
            }

            /*
             * 2. Lock Sale dan validasi kepemilikan.
             */
            $sale = Sale::query()
                ->whereKey($saleId)
                ->where('store_id', $store->id)
                ->where('user_id', $lockedUser->id)
                ->lockForUpdate()
                ->first();

            if (! $sale || $sale->status !== Sale::STATUS_DRAFT) {
                throw ValidationException::withMessages([
                    'sale' => 'Transaksi tidak ditemukan atau sudah diproses.',
                ]);
            }

            /*
             * 3. Ambil item transaksi secara berurutan.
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
                    'sale' => 'Transaksi sudah memiliki pembayaran.',
                ]);
            }

            /*
             * 5. Lock semua produk berdasarkan ID.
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
             * 6. Validasi produk masih aktif.
             */
            foreach ($productIds as $productId) {
                $product = $products->get($productId);

                if (! $product || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'product' => 'Terdapat produk yang sudah tidak aktif.',
                    ]);
                }
            }

            /*
             * 7. Lock stok berdasarkan product_id.
             */
            $stocks = InventoryStock::query()
                ->where('store_id', $store->id)
                ->whereIn('product_id', $productIds)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            /*
             * 8. Validasi ketersediaan stok dan hitung subtotal.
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
                        'quantity' => "Stok produk {$item->product_name} tidak mencukupi.",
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
             * 9. Hitung ulang total transaksi.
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
                    'sale' => 'Total transaksi tidak valid.',
                ]);
            }

            $sale->update([
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
            ]);

            /*
             * 10. Validasi metode pembayaran Cash aktif.
             */
            $paymentMethod = PaymentMethod::query()
                ->where('code', 'cash')
                ->lockForUpdate()
                ->first();

            if (! $paymentMethod || ! $paymentMethod->is_active) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Metode pembayaran Cash tidak tersedia.',
                ]);
            }

            /*
             * 11. Validasi uang yang diterima.
             */
            if ($receivedAmount < $totalAmount) {
                throw ValidationException::withMessages([
                    'received_amount' => 'Uang yang diterima kurang dari total transaksi.',
                ]);
            }

            /*
             * 12. Buat pembayaran.
             */
            $sale->payments()->create([
                'payment_method_id' => $paymentMethod->id,
                'amount' => $totalAmount,
                'received_amount' => $receivedAmount,
                'change_amount' => $receivedAmount - $totalAmount,
                'status' => Payment::STATUS_PAID,
                'paid_at' => now(),
            ]);

            /*
             * 13. Kurangi stok dan catat stock movement.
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
                    'notes' => 'Penjualan ' . $sale->invoice_number,
                ]);
            }

            /*
             * 14. Selesaikan transaksi.
             */
            $sale->update([
                'status' => Sale::STATUS_COMPLETED,
                'completed_at' => now(),
            ]);

            return $sale->fresh([
                'store',
                'user',
                'items',
                'payments.paymentMethod',
            ]);
        }, 3);
    }
}
