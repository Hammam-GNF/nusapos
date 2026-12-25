<?php

namespace Database\Seeders\Demo;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\Sales\SaleCartService;
use App\Services\Sales\SaleCheckoutService;
use App\Services\Shifts\CashierShiftService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSalesSeeder extends Seeder
{
    public function run(): void
    {
        if (
            ! app()->environment('demo')
            || DB::connection()->getDatabaseName() !== 'nusapos_demo'
        ) {
            throw new RuntimeException(
                'Demo sales seeding is only allowed on nusapos_demo.'
            );
        }

        $store = Store::query()
            ->where('code', 'NUSA-DEMO')
            ->firstOrFail();

        $cashier = User::query()
            ->where('email', 'cashier@nusapos.test')
            ->where('store_id', $store->id)
            ->firstOrFail();

        if (
            Sale::query()->where('store_id', $store->id)->exists()
            || CashierShift::query()->where('store_id', $store->id)->exists()
        ) {
            throw new RuntimeException(
                'Sales or cashier shifts already exist. Seeding aborted.'
            );
        }

        $methods = PaymentMethod::query()
            ->where('is_active', true)
            ->whereIn('code', ['cash', 'transfer', 'qris'])
            ->get()
            ->keyBy('code');

        foreach (['cash', 'transfer', 'qris'] as $code) {
            if (! $methods->has($code)) {
                throw new RuntimeException(
                    "Missing active payment method: {$code}."
                );
            }
        }

        $customers = Customer::query()
            ->orderBy('id')
            ->get();

        $lowStockProductIds = Product::query()
            ->whereIn('sku', ['DEMO-0024', 'DEMO-0025'])
            ->pluck('id');

        if ($lowStockProductIds->count() !== 2) {
            throw new RuntimeException(
                'Low-stock demo products are missing.'
            );
        }

        $productIds = InventoryStock::query()
            ->where('store_id', $store->id)
            ->where('quantity', '>=', 2)
            ->whereNotIn('product_id', $lowStockProductIds)
            ->orderBy('product_id')
            ->pluck('product_id')
            ->values();

        if ($productIds->count() < 2) {
            throw new RuntimeException(
                'At least two stocked products are required.'
            );
        }

        $shifts = app(CashierShiftService::class);
        $cart = app(SaleCartService::class);
        $checkout = app(SaleCheckoutService::class);

        $seededAt = now();
        $today = $seededAt->copy()->startOfDay();

        $dailyCounts = [4, 5, 3, 6, 4, 5, 4, 6, 5, 4];
        $methodSequence = ['cash', 'qris', 'cash', 'transfer', 'qris'];
        $transactionIndex = 0;

        try {
            DB::transaction(function () use (
                $store,
                $cashier,
                $methods,
                $customers,
                $productIds,
                $shifts,
                $cart,
                $checkout,
                $today,
                $seededAt,
                $dailyCounts,
                $methodSequence,
                &$transactionIndex
            ): void {
                for ($day = 9; $day >= 0; $day--) {
                    $isToday = $day === 0;

                    $shiftStart = $isToday
                        ? $today->copy()
                        : $today->copy()->subDays($day)->setTime(8, 0);

                    Carbon::setTestNow($shiftStart);

                    $openingBalance = 200000;

                    $shift = $shifts->open(
                        $cashier,
                        $openingBalance
                    );

                    for ($i = 0; $i < $dailyCounts[$day]; $i++) {
                        $saleTime = $isToday
                            ? $today->copy()->addSeconds(
                                (int) floor(
                                    $today->diffInSeconds($seededAt)
                                    * ($i + 1)
                                    / $dailyCounts[$day]
                                )
                            )
                            : $shiftStart->copy()->addMinutes(60 + $i * 90);

                        Carbon::setTestNow($saleTime);

                        $available = InventoryStock::query()
                            ->where('store_id', $store->id)
                            ->whereIn('product_id', $productIds)
                            ->where('quantity', '>=', 2)
                            ->orderBy('product_id')
                            ->pluck('product_id')
                            ->values();

                        if ($available->isEmpty()) {
                            throw new RuntimeException(
                                'Insufficient demo inventory for sales.'
                            );
                        }

                        $sale = $cart->getOrCreateDraft($cashier);

                        $firstIndex = $transactionIndex % $available->count();

                        $cart->addItem(
                            $cashier,
                            (int) $available[$firstIndex],
                            '2'
                        );

                        if ($available->count() > 1) {
                            $secondIndex = ($firstIndex + 1)
                                % $available->count();

                            $cart->addItem(
                                $cashier,
                                (int) $available[$secondIndex],
                                '2'
                            );
                        }

                        if (
                            $customers->isNotEmpty()
                            && $transactionIndex % 3 === 0
                        ) {
                            $customer = $customers[
                                $transactionIndex % $customers->count()
                            ];

                            $cart->setCustomer(
                                $cashier,
                                $sale->id,
                                $customer->id
                            );
                        }

                        $sale->refresh();

                        $methodCode = $methodSequence[
                            $transactionIndex % count($methodSequence)
                        ];

                        $method = $methods->get($methodCode);

                        $receivedAmount = $methodCode === 'cash'
                            ? (int) (ceil($sale->total_amount / 10000) * 10000)
                            : null;

                        $reference = $methodCode === 'cash'
                            ? null
                            : sprintf('DEMO-PAY-%04d', $transactionIndex + 1);

                        $checkout->checkout(
                            $cashier,
                            $sale->id,
                            $method->id,
                            $receivedAmount,
                            $reference
                        );

                        $transactionIndex++;
                    }

                    if (! $isToday) {
                        Carbon::setTestNow(
                            $shiftStart->copy()->setTime(17, 0)
                        );

                        $cashSales = (int) DB::table('payments')
                            ->join('sales', 'sales.id', '=', 'payments.sale_id')
                            ->join(
                                'payment_methods',
                                'payment_methods.id',
                                '=',
                                'payments.payment_method_id'
                            )
                            ->where('sales.cashier_shift_id', $shift->id)
                            ->where('payments.status', 'paid')
                            ->where('payment_methods.code', 'cash')
                            ->sum('payments.amount');

                        $shifts->close(
                            $cashier,
                            $shift->id,
                            $openingBalance + $cashSales,
                            'Demo shift reconciliation.'
                        );
                    }
                }
            });
        } finally {
            Carbon::setTestNow();
        }
    }
}
