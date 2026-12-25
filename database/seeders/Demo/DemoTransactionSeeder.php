<?php

namespace Database\Seeders\Demo;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\GoodsReceiptInventoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DemoTransactionSeeder extends Seeder
{
    public function run(): void
    {
        if (
            ! app()->environment('demo')
            || DB::connection()->getDatabaseName() !== 'nusapos_demo'
        ) {
            throw new RuntimeException(
                'Demo transactions can only be seeded in the nusapos_demo database.'
            );
        }

        DB::transaction(function (): void {
            $this->seedProcurement();
        }, 3);
    }

    private function seedProcurement(): void
    {
        $store = Store::where('code', 'NUSA-DEMO')->firstOrFail();

        $admin = User::where('email', 'admin@nusapos.test')
            ->firstOrFail();

        /*
         * Prevent duplicate purchase orders when rerunning the seeder.
         */
        if (
            Purchase::where('store_id', $store->id)
                ->where('notes', 'like', '[DEMO]%')
                ->exists()
        ) {
            throw new RuntimeException(
                'Demo purchase orders already exist. Do not seed them twice.'
            );
        }

        $orders = [
            [
                'supplier' => 'Nusa Beverage Distribution',
                'days_ago' => 14,
                'received' => true,
                'items' => [
                    'DEMO-0001' => 60,
                    'DEMO-0002' => 25,
                    'DEMO-0003' => 40,
                    'DEMO-0004' => 30,
                    'DEMO-0005' => 35,
                ],
            ],
            [
                'supplier' => 'Kita Food Supply',
                'days_ago' => 10,
                'received' => true,
                'items' => [
                    'DEMO-0006' => 25,
                    'DEMO-0007' => 25,
                    'DEMO-0008' => 30,
                    'DEMO-0009' => 15,
                    'DEMO-0010' => 20,
                    'DEMO-0011' => 60,
                    'DEMO-0012' => 40,
                    'DEMO-0013' => 35,
                    'DEMO-0014' => 15,
                    'DEMO-0015' => 20,
                ],
            ],
            [
                'supplier' => 'Daily Household Supply',
                'days_ago' => 6,
                'received' => true,
                'items' => [
                    'DEMO-0016' => 25,
                    'DEMO-0017' => 15,
                    'DEMO-0018' => 20,
                    'DEMO-0019' => 25,
                    'DEMO-0020' => 20,
                    'DEMO-0021' => 20,
                    'DEMO-0022' => 15,
                    'DEMO-0023' => 20,
                    'DEMO-0024' => 3,
                    'DEMO-0025' => 5,
                ],
            ],
            [
                'supplier' => 'Nusa Beverage Distribution',
                'days_ago' => 2,
                'received' => true,
                'items' => [
                    'DEMO-0001' => 30,
                    'DEMO-0003' => 20,
                    'DEMO-0005' => 25,
                ],
            ],
            [
                'supplier' => 'Kita Food Supply',
                'days_ago' => 1,
                'received' => false,
                'items' => [
                    'DEMO-0006' => 20,
                    'DEMO-0008' => 30,
                    'DEMO-0011' => 40,
                ],
            ],
        ];

        foreach ($orders as $order) {
            $supplier = Supplier::where('name', $order['supplier'])
                ->where('is_active', true)
                ->firstOrFail();

            $purchaseDate = now()->subDays($order['days_ago']);

            $items = [];
            $subtotal = 0;

            foreach ($order['items'] as $sku => $quantity) {
                $product = Product::with('unit')
                    ->where('sku', $sku)
                    ->where('is_active', true)
                    ->firstOrFail();

                if (! $product->unit) {
                    throw new RuntimeException(
                        "Product {$sku} does not have a unit."
                    );
                }

                $unitCost = $product->purchase_price;
                $lineSubtotal = $quantity * $unitCost;

                $subtotal += $lineSubtotal;

                $items[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'unit_name' => $product->unit->name,
                    'unit_abbreviation' => $product->unit->abbreviation,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $purchase = Purchase::create([
                'store_id' => $store->id,
                'supplier_id' => $supplier->id,
                'user_id' => $admin->id,
                'purchase_number' => 'PO-'
                    .$purchaseDate->format('Ymd')
                    .'-'.Str::ulid(),
                'purchase_date' => $purchaseDate->toDateString(),
                'status' => 'ordered',
                'subtotal' => $subtotal,
                'discount_amount' => 0,
                'total_amount' => $subtotal,
                'notes' => '[DEMO] Supplier replenishment order.',
            ]);

            foreach ($items as $item) {
                $purchase->items()->create($item);
            }

            if (! $order['received']) {
                continue;
            }

            $receiptDate = $purchaseDate->copy()->addDay();

            $receipt = GoodsReceipt::create([
                'purchase_id' => $purchase->id,
                'user_id' => $admin->id,
                'receipt_number' => 'GR-'
                    .$receiptDate->format('Ymd')
                    .'-'.Str::ulid(),
                'received_date' => $receiptDate->toDateString(),
                'notes' => '[DEMO] Goods received in full.',
            ]);

            foreach ($purchase->items()->get() as $item) {
                $receipt->items()->create([
                    'purchase_item_id' => $item->id,
                    'quantity' => $item->quantity,
                    'unit_cost' => $item->unit_cost,
                    'subtotal' => $item->subtotal,
                ]);
            }

            app(GoodsReceiptInventoryService::class)
                ->process($receipt);

            $purchase->update([
                'status' => 'received',
            ]);
        }
    }
}
