<?php

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Services\Inventory\GoodsReceiptInventoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public Purchase $purchase;

    public string $received_date = '';

    public string $notes = '';

    public array $items = [];

    public function mount(Purchase $purchase): void
    {
        Gate::authorize('manage-procurement');

        $this->purchase = Purchase::query()
            ->where('store_id', auth()->user()->store_id)
            ->with('supplier')
            ->findOrFail($purchase->id);

        if (! in_array($this->purchase->status, ['ordered', 'partially_received'], true)) {
            abort(403, 'This purchase order is not available for goods receiving.');
        }

        $this->received_date = now()->toDateString();

        $this->items = $this->purchase->items
            ->map(fn (PurchaseItem $item) => [
                'purchase_item_id' => (string) $item->id,
                'quantity' => '',
                'unit_cost' => (string) $item->unit_cost,
            ])
            ->values()
            ->all();
    }

    protected function rules(): array
    {
        return [
            'received_date' => [
                'required',
                'date_format:Y-m-d',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'items' => [
                'required',
                'array',
                'min:1',
                'max:50',
            ],

            'items.*.purchase_item_id' => [
                'required',
                'integer',
                'distinct',
            ],

            'items.*.quantity' => [
                'nullable',
                'numeric',
                'gt:0',
                'max:1000000',
                'decimal:0,3',
            ],

            'items.*.unit_cost' => [
                'nullable',
                'integer',
                'min:0',
                'max:1000000000',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'received_date.required' => 'Tanggal penerimaan wajib diisi.',
            'received_date.date_format' => 'Format tanggal penerimaan tidak valid.',

            'notes.string' => 'Catatan harus berupa teks.',
            'notes.max' => 'Catatan maksimal 5.000 karakter.',

            'items.required' => 'Data barang penerimaan tidak ditemukan.',
            'items.array' => 'Format daftar barang tidak valid.',
            'items.min' => 'Minimal harus ada satu barang dalam daftar.',
            'items.max' => 'Maksimal 50 barang dapat diterima sekaligus.',

            'items.*.purchase_item_id.required' => 'Data produk tidak valid.',
            'items.*.purchase_item_id.integer' => 'Data produk tidak valid.',
            'items.*.purchase_item_id.distinct' => 'Produk yang sama tidak boleh tercantum lebih dari satu kali.',

            'items.*.quantity.numeric' => 'Jumlah barang harus berupa angka.',
            'items.*.quantity.gt' => 'Jumlah barang yang diterima harus lebih dari 0.',
            'items.*.quantity.max' => 'Jumlah barang yang diterima terlalu besar.',
            'items.*.quantity.decimal' => 'Jumlah barang maksimal menggunakan tiga angka di belakang koma.',

            'items.*.unit_cost.integer' => 'Harga satuan harus berupa angka bulat.',
            'items.*.unit_cost.min' => 'Harga satuan tidak boleh kurang dari 0.',
            'items.*.unit_cost.max' => 'Harga satuan terlalu besar.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'received_date' => 'tanggal penerimaan',
            'notes' => 'catatan',
            'items' => 'daftar barang',
            'items.*.purchase_item_id' => 'produk',
            'items.*.quantity' => 'jumlah barang yang diterima',
            'items.*.unit_cost' => 'harga satuan aktual',
        ];
    }

    private function getOutstandingQuantityMilli(int $purchaseItemId): int
    {
        $purchaseItem = PurchaseItem::query()
            ->where('purchase_id', $this->purchase->id)
            ->find($purchaseItemId);

        if (! $purchaseItem) {
            return 0;
        }

        $receivedQuantities = $this->getReceivedQuantities(
            $this->purchase->id
        );

        $orderedQuantityMilli = $this->quantityToMilli(
            (string) $purchaseItem->quantity
        );

        $previouslyReceivedMilli = $receivedQuantities[$purchaseItemId] ?? 0;

        return max(0, $orderedQuantityMilli - $previouslyReceivedMilli);
    }

    public function adjustReceivingQuantity(int $index, int $direction): void
    {
        Gate::authorize('manage-procurement');

        if (! array_key_exists($index, $this->items)) {
            return;
        }

        if (! in_array($direction, [-1, 1], true)) {
            return;
        }

        $purchaseItemId = (int) ($this->items[$index]['purchase_item_id'] ?? 0);

        if ($purchaseItemId <= 0) {
            return;
        }

        $outstandingMilli = $this->getOutstandingQuantityMilli(
            $purchaseItemId
        );

        if ($outstandingMilli <= 0) {
            return;
        }

        $current = $this->items[$index]['quantity'] ?? '';

        $currentMilli = is_numeric($current)
            ? (int) round((float) $current * 1000)
            : 0;

        $quantityMilli = $currentMilli + ($direction * 1000);

        $quantityMilli = max(
            0,
            min($outstandingMilli, $quantityMilli)
        );

        $this->items[$index]['quantity'] = $quantityMilli === 0
            ? ''
            : $this->formatQuantityForInput($quantityMilli);

        $this->resetValidation("items.{$index}.quantity");
    }

    public function adjustReceivingUnitCost(int $index, int $direction): void
    {
        Gate::authorize('manage-procurement');

        if (! array_key_exists($index, $this->items)) {
            return;
        }

        if (! in_array($direction, [-1, 1], true)) {
            return;
        }

        $purchaseItemId = (int) ($this->items[$index]['purchase_item_id'] ?? 0);

        if ($purchaseItemId <= 0) {
            return;
        }

        if ($this->getOutstandingQuantityMilli($purchaseItemId) <= 0) {
            return;
        }

        $current = $this->items[$index]['unit_cost'] ?? '0';

        $unitCost = is_numeric($current)
            ? (int) $current
            : 0;

        $unitCost += $direction * 1000;

        $unitCost = max(0, min(1000000000, $unitCost));

        $this->items[$index]['unit_cost'] = (string) $unitCost;

        $this->resetValidation("items.{$index}.unit_cost");
    }

    /**
     * Convert a decimal quantity into integer thousandths.
     *
     * Example:
     * 2       = 2000
     * 2.5     = 2500
     * 2.125   = 2125
     */
    private function quantityToMilli(string $quantity): int
    {
        $quantity = trim($quantity);

        [$whole, $fraction] = array_pad(
            explode('.', $quantity, 2),
            2,
            ''
        );

        $fraction = str_pad($fraction, 3, '0');

        return ((int) $whole * 1000)
            + (int) substr($fraction, 0, 3);
    }

    /**
     * Convert integer thousandths into a decimal string.
     */
    private function milliToDecimal(int $quantityMilli): string
    {
        $whole = intdiv($quantityMilli, 1000);

        $fraction = $quantityMilli % 1000;

        return $whole.'.'.str_pad(
            (string) $fraction,
            3,
            '0',
            STR_PAD_LEFT
        );
    }

    private function formatQuantityForDisplay(int $quantityMilli): string
    {
        $whole = intdiv($quantityMilli, 1000);
        $fraction = $quantityMilli % 1000;

        if ($fraction === 0) {
            return (string) $whole;
        }

        $formattedFraction = rtrim(
            str_pad((string) $fraction, 3, '0', STR_PAD_LEFT),
            '0'
        );

        return $whole.','.$formattedFraction;
    }

    private function formatQuantityForInput(int $quantityMilli): string
    {
        $whole = intdiv($quantityMilli, 1000);
        $fraction = $quantityMilli % 1000;

        if ($fraction === 0) {
            return (string) $whole;
        }

        $formattedFraction = rtrim(
            str_pad((string) $fraction, 3, '0', STR_PAD_LEFT),
            '0'
        );

        return $whole.'.'.$formattedFraction;
    }

    /**
     * Calculate subtotal using integer arithmetic.
     */
    private function calculateLineSubtotal(
        int $quantityMilli,
        int $unitCost
    ): int {
        return intdiv(
            ($quantityMilli * $unitCost) + 500,
            1000
        );
    }

    /**
     * Get previously received quantities for this purchase order.
     */
    private function getReceivedQuantities(int $purchaseId): array
    {
        return GoodsReceiptItem::query()
            ->join(
                'goods_receipts',
                'goods_receipt_items.goods_receipt_id',
                '=',
                'goods_receipts.id'
            )
            ->where('goods_receipts.purchase_id', $purchaseId)
            ->selectRaw(
                'goods_receipt_items.purchase_item_id,
                SUM(goods_receipt_items.quantity) AS total_received'
            )
            ->groupBy('goods_receipt_items.purchase_item_id')
            ->pluck('total_received', 'purchase_item_id')
            ->map(fn ($quantity) => $this->quantityToMilli((string) $quantity))
            ->all();
    }

    /**
     * Save a goods receipt.
     */
    public function save(): void
    {
        Gate::authorize('manage-procurement');

        $validated = $this->validate();

        $storeId = auth()->user()->store_id;
        $userId = auth()->id();

        $goodsReceipt = DB::transaction(function () use (
            $validated,
            $storeId,
            $userId
        ) {
            /*
             * Lock the parent purchase order first.
             *
             * All receiving processes must lock this same row
             * to prevent concurrent over-receiving.
             */
            $purchase = Purchase::query()
                ->where('store_id', $storeId)
                ->lockForUpdate()
                ->findOrFail($this->purchase->id);

            if (! in_array($purchase->status, ['ordered', 'partially_received'], true)) {
                throw ValidationException::withMessages([
                    'purchase' => 'Pesanan pembelian ini tidak dapat menerima barang. Periksa status pesanan terlebih dahulu.',
                ]);
            }

            /*
             * Lock all purchase items belonging to this PO.
             */
            $purchaseItems = PurchaseItem::query()
                ->where('purchase_id', $purchase->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($purchaseItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Pesanan pembelian ini belum memiliki produk.',
                ]);
            }

            /*
             * Get quantities received from previous receipts.
             */
            $previouslyReceived = $this->getReceivedQuantities(
                $purchase->id
            );

            $receiptItems = [];

            $newReceivedQuantities = [];

            $hasReceivedItem = false;

            foreach ($validated['items'] as $index => $submittedItem) {
                $purchaseItemId = (int) $submittedItem['purchase_item_id'];

                /*
                 * Ensure the submitted item belongs to this PO.
                 */
                $purchaseItem = $purchaseItems->get($purchaseItemId);

                if (! $purchaseItem) {
                    throw ValidationException::withMessages([
                        "items.{$index}.purchase_item_id" =>
                            'Produk tidak ditemukan dalam pesanan pembelian ini. Silakan muat ulang halaman.',
                    ]);
                }

                $quantity = $submittedItem['quantity'] ?? '';

                /*
                 * Empty quantity means this item was not received.
                 */
                if ($quantity === '') {
                    continue;
                }

                $unitCost = $submittedItem['unit_cost'] ?? '';

                if ($unitCost === '') {
                    throw ValidationException::withMessages([
                        "items.{$index}.unit_cost" =>
                            'Harga satuan aktual wajib diisi untuk barang yang diterima.',
                    ]);
                }

                $quantityMilli = $this->quantityToMilli(
                    (string) $quantity
                );

                $orderedQuantityMilli = $this->quantityToMilli(
                    (string) $purchaseItem->quantity
                );

                $previousQuantityMilli = $previouslyReceived[$purchaseItemId] ?? 0;

                $outstandingQuantityMilli = $orderedQuantityMilli
                    - $previousQuantityMilli;

                if ($outstandingQuantityMilli <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" =>
                            'Seluruh jumlah produk ini sudah diterima sebelumnya.',
                    ]);
                }

                if ($quantityMilli > $outstandingQuantityMilli) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" =>
                            'Jumlah penerimaan melebihi sisa pesanan. Sisa barang yang belum diterima: '
                            .$this->formatQuantityForDisplay($outstandingQuantityMilli).'.',
                    ]);
                }

                $unitCost = (int) $unitCost;

                $lineSubtotal = $this->calculateLineSubtotal(
                    $quantityMilli,
                    $unitCost
                );

                $receiptItems[] = [
                    'purchase_item_id' => $purchaseItem->id,
                    'quantity' => $this->milliToDecimal($quantityMilli),
                    'unit_cost' => $unitCost,
                    'subtotal' => $lineSubtotal,
                ];

                $newReceivedQuantities[$purchaseItemId] = $quantityMilli;

                $hasReceivedItem = true;
            }

            if (! $hasReceivedItem) {
                throw ValidationException::withMessages([
                    'items' => 'Masukkan jumlah barang yang diterima pada minimal satu produk.',
                ]);
            }

            /*
             * Create Goods Receipt header.
             */
            $goodsReceipt = GoodsReceipt::create([
                'purchase_id' => $purchase->id,
                'user_id' => $userId,
                'receipt_number' => 'GR-'
                    .now()->format('Ymd')
                    .'-'
                    .Str::ulid(),
                'received_date' => $validated['received_date'],
                'notes' => filled($validated['notes'])
                    ? trim($validated['notes'])
                    : null,
            ]);

            /*
             * Create Goods Receipt items.
             */
            foreach ($receiptItems as $receiptItem) {
                $goodsReceipt->items()->create($receiptItem);
            }

            /*
             * Process received goods into inventory.
             *
             * Inventory updates, stock movements, and the processing marker
             * are part of the same transaction as goods receipt creation.
             */
            app(GoodsReceiptInventoryService::class)->process($goodsReceipt);

            /*
             * Determine the new PO status.
             */
            $allItemsFullyReceived = true;

            foreach ($purchaseItems as $purchaseItem) {
                $purchaseItemId = $purchaseItem->id;

                $orderedQuantityMilli = $this->quantityToMilli(
                    (string) $purchaseItem->quantity
                );

                $previousQuantityMilli = $previouslyReceived[$purchaseItemId] ?? 0;

                $newQuantityMilli = $newReceivedQuantities[$purchaseItemId] ?? 0;

                $totalReceivedMilli = $previousQuantityMilli
                    + $newQuantityMilli;

                if ($totalReceivedMilli < $orderedQuantityMilli) {
                    $allItemsFullyReceived = false;
                    break;
                }
            }

            $purchase->update([
                'status' => $allItemsFullyReceived
                    ? 'received'
                    : 'partially_received',
            ]);

            return $goodsReceipt;
        }, 3);

        session()->flash(
            'success',
            'Goods Receipt berhasil disimpan.'
        );

        $this->redirectRoute(
            'procurement.goods-receipts.show',
            ['goodsReceipt' => $goodsReceipt->id],
            navigate: true
        );
    }

    /**
     * Load receipt quantities for display.
     */
    public function with(): array
    {
        $receivedQuantities = $this->getReceivedQuantities(
            $this->purchase->id
        );

        $purchaseItems = $this->purchase->items
            ->map(function (PurchaseItem $item) use ($receivedQuantities) {
                $orderedQuantityMilli = $this->quantityToMilli(
                    (string) $item->quantity
                );

                $receivedQuantityMilli = $receivedQuantities[$item->id] ?? 0;

                $outstandingQuantityMilli = max(
                    0,
                    $orderedQuantityMilli - $receivedQuantityMilli
                );

                return [
                    'item' => $item,
                    'ordered_quantity' => $this->milliToDecimal(
                        $orderedQuantityMilli
                    ),
                    'received_quantity' => $this->milliToDecimal(
                        $receivedQuantityMilli
                    ),
                    'outstanding_quantity' => $this->milliToDecimal(
                        $outstandingQuantityMilli
                    ),
                ];
            });

        return [
            'purchaseItems' => $purchaseItems,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <a
            href="{{ route('procurement.purchases.show', $purchase->id) }}"
            wire:navigate
            class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
        >
            &larr; Back to Purchase Order
        </a>

        <h2 class="mt-2 text-2xl font-semibold text-gray-900">
            Create Goods Receipt
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Record goods actually received from the supplier.
        </p>
    </div>

    {{-- Validation Error --}}
    @error('purchase')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $message }}
        </div>
    @enderror

    {{-- Purchase Information --}}
    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Purchase Order Information
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Reference information for this goods receipt.
            </p>
        </div>

        <dl class="grid grid-cols-1 gap-5 sm:grid-cols-2">

            <div>
                <dt class="text-sm text-gray-500">
                    PO Number
                </dt>

                <dd class="mt-1 text-sm font-semibold text-gray-900">
                    {{ $purchase->purchase_number }}
                </dd>
            </div>

            <div>
                <dt class="text-sm text-gray-500">
                    Supplier
                </dt>

                <dd class="mt-1 text-sm font-medium text-gray-900">
                    {{ $purchase->supplier->name }}
                </dd>
            </div>

            <div>
                <dt class="text-sm text-gray-500">
                    Purchase Date
                </dt>

                <dd class="mt-1 text-sm font-medium text-gray-900">
                    {{ $purchase->purchase_date->format('d M Y') }}
                </dd>
            </div>

            <div>
                <dt class="text-sm text-gray-500">
                    PO Status
                </dt>

                <dd class="mt-1">
                    @if ($purchase->status === 'ordered')
                        <span class="inline-flex rounded-full bg-blue-100 px-3 py-1 text-xs font-medium text-blue-700">
                            Ordered
                        </span>
                    @else
                        <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-700">
                            Partially Received
                        </span>
                    @endif
                </dd>
            </div>

        </dl>

    </section>

    {{-- Goods Receipt Information --}}
    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Goods Receipt Information
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Enter the actual date and additional receiving information.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

            {{-- Received Date --}}
            <div>
                <label
                    for="received_date"
                    class="block text-sm font-medium text-gray-700"
                >
                    Received Date <span class="text-red-500">*</span>
                </label>

                <input
                    wire:model="received_date"
                    id="received_date"
                    type="date"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >

                <x-input-error
                    :messages="$errors->get('received_date')"
                    class="mt-2"
                />
            </div>

            {{-- Notes --}}
            <div class="sm:col-span-2">
                <label
                    for="notes"
                    class="block text-sm font-medium text-gray-700"
                >
                    Notes
                </label>

                <textarea
                    wire:model="notes"
                    id="notes"
                    rows="3"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    placeholder="Additional information about this goods receipt..."
                ></textarea>

                <x-input-error
                    :messages="$errors->get('notes')"
                    class="mt-2"
                />
            </div>

        </div>

    </section>

    {{-- Receiving Items --}}
    <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="border-b border-gray-200 p-5">

            <h3 class="text-lg font-semibold text-gray-900">
                Receiving Items
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Enter the actual quantity and unit cost for each received item.
                Leave quantity empty if the item has not been received.
            </p>

        </div>

        <div class="space-y-5 p-5">

            @foreach ($purchaseItems as $index => $row)
                @php
                    $item = $row['item'];
                @endphp

                <div
                    wire:key="receiving-item-{{ $item->id }}"
                    class="rounded-lg border border-gray-200 p-4"
                >

                    <div class="mb-4">

                        <h4 class="text-sm font-semibold text-gray-900">
                            {{ $item->product_name }}
                        </h4>

                        <p class="mt-1 text-xs text-gray-500">
                            SKU: {{ $item->sku }}
                        </p>

                        <p class="text-xs text-gray-500">
                            Unit:
                            {{ $item->unit_name }}
                            ({{ $item->unit_abbreviation }})
                        </p>

                    </div>

                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-4">

                        {{-- Ordered Quantity --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700">
                                Ordered Quantity
                            </label>

                            <div class="mt-1 rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-700">
                                {{ rtrim(rtrim(number_format((float) $row['ordered_quantity'], 3, ',', ''), '0'), ',') }}
                            </div>
                        </div>

                        {{-- Previously Received --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700">
                                Previously Received
                            </label>

                            <div class="mt-1 rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-700">
                                {{ rtrim(rtrim(number_format((float) $row['received_quantity'], 3, ',', ''), '0'), ',') }}
                            </div>
                        </div>

                        {{-- Outstanding Quantity --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700">
                                Outstanding Quantity
                            </label>

                            <div class="mt-1 rounded-md bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-700">
                                {{ rtrim(rtrim(number_format((float) $row['outstanding_quantity'], 3, ',', ''), '0'), ',') }}
                            </div>
                        </div>

                        {{-- Receiving Quantity --}}
                        <div>
                            <label
                                for="receiving-quantity-{{ $index }}"
                                class="block text-sm font-medium text-gray-700"
                            >
                                Receiving Quantity
                            </label>

                                <div class="mt-1 flex items-stretch gap-2">
                                    <button
                                        type="button"
                                        wire:click="adjustReceivingQuantity({{ $index }}, -1)"
                                        @disabled((float) $row['outstanding_quantity'] <= 0)
                                        class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-50"
                                        aria-label="Kurangi jumlah penerimaan"
                                    >
                                        -
                                    </button>

                                    <input
                                        wire:model.blur="items.{{ $index }}.quantity"
                                        id="receiving-quantity-{{ $index }}"
                                        type="number"
                                        min="0.001"
                                        max="1000000"
                                        step="any"
                                        onwheel="this.blur()"
                                        @disabled((float) $row['outstanding_quantity'] <= 0)
                                        class="[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none mt-1 block w-full min-w-0 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100 disabled:text-gray-400"
                                        placeholder="Masukkan jumlah"
                                    >

                                    <button
                                        type="button"
                                        wire:click="adjustReceivingQuantity({{ $index }}, 1)"
                                        @disabled((float) $row['outstanding_quantity'] <= 0)
                                        class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-50"
                                        aria-label="Tambah jumlah penerimaan"
                                    >
                                        +
                                    </button>
                                </div>

                            <x-input-error
                                :messages="$errors->get('items.'.$index.'.quantity')"
                                class="mt-2"
                            />
                        </div>

                        {{-- Actual Unit Cost --}}
                        <div class="md:col-span-2">
                            <label
                                for="receiving-unit-cost-{{ $index }}"
                                class="block text-sm font-medium text-gray-700"
                            >
                                Actual Unit Cost (Rp)
                            </label>

                                <div class="mt-1 flex items-stretch gap-2">
                                    <button
                                        type="button"
                                        wire:click="adjustReceivingUnitCost({{ $index }}, -1)"
                                        @disabled((float) $row['outstanding_quantity'] <= 0)
                                        class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-50"
                                        aria-label="Kurangi harga satuan aktual"
                                    >
                                        −
                                    </button>

                                    <input
                                        wire:model.blur="items.{{ $index }}.unit_cost"
                                        id="receiving-unit-cost-{{ $index }}"
                                        type="number"
                                        min="0"
                                        max="1000000000"
                                        step="1"
                                        @disabled((float) $row['outstanding_quantity'] <= 0)
                                        class="[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none mt-1 block w-full min-w-0 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100 disabled:text-gray-400"
                                    >

                                    <button
                                        type="button"
                                        wire:click="adjustReceivingUnitCost({{ $index }}, 1)"
                                        @disabled((float) $row['outstanding_quantity'] <= 0)
                                        class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-50"
                                        aria-label="Tambah harga satuan aktual"
                                    >
                                        +
                                    </button>
                                </div>

                            <x-input-error
                                :messages="$errors->get('items.'.$index.'.unit_cost')"
                                class="mt-2"
                            />

                            <p class="mt-1 text-xs text-gray-500">
                                Planned PO cost:
                                Rp {{ number_format($item->unit_cost, 0, ',', '.') }}
                            </p>
                        </div>

                    </div>

                </div>
            @endforeach

            <x-input-error
                :messages="$errors->get('items')"
                class="mt-2"
            />

        </div>

    </section>

    {{-- Actions --}}
    <div class="flex flex-wrap justify-end gap-3">

        <a
            href="{{ route('procurement.purchases.show', $purchase->id) }}"
            wire:navigate
            class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50"
        >
            Cancel
        </a>

        <x-primary-button
            type="button"
            wire:click="save"
            wire:loading.attr="disabled"
            wire:target="save"
        >
            <span wire:loading.remove wire:target="save">
                Save Goods Receipt
            </span>

            <span wire:loading wire:target="save">
                Saving...
            </span>
        </x-primary-button>

    </div>

</div>
