<?php

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component {
    public Purchase $purchase;

    public string $supplier_id = '';

    public string $purchase_date = '';

    public string $notes = '';

    public string $discount_amount = '0';

    public array $items = [];

    public function mount(Purchase $purchase): void
    {
        Gate::authorize('manage-procurement');

        $this->purchase = Purchase::query()
            ->where('store_id', auth()->user()->store_id)
            ->with('items')
            ->findOrFail($purchase->id);

        abort_unless($this->purchase->status === 'draft', 403);

        $this->supplier_id = (string) $this->purchase->supplier_id;
        $this->purchase_date = $this->purchase->purchase_date->format('Y-m-d');
        $this->notes = $this->purchase->notes ?? '';
        $this->discount_amount = (string) $this->purchase->discount_amount;

        $this->items = $this->purchase->items->map(function ($item) {
            $quantity = rtrim(
                rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'),
                '.'
            );

            return [
                'product_id' => (string) $item->product_id,
                'quantity' => $quantity,
                'unit_cost' => (string) $item->unit_cost,
            ];
        })->toArray();
    }

    protected function rules(): array
    {
        return [
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('suppliers', 'id')->where('is_active', true),
            ],
            'purchase_date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
            'discount_amount' => [
                'required',
                'integer',
                'min:0',
                'max:9000000000000000000',
            ],
            'items' => [
                'required',
                'array',
                'min:1',
                'max:50',
            ],
            'items.*.product_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('products', 'id')->where('is_active', true),
            ],
            'items.*.quantity' => [
                'required',
                'numeric',
                'gt:0',
                'max:1000000',
                'decimal:0,3',
            ],
            'items.*.unit_cost' => [
                'required',
                'integer',
                'min:0',
                'max:1000000000',
            ],
        ];
    }

    public function addItem(): void
    {
        Gate::authorize('manage-procurement');

        $this->items[] = [
            'product_id' => '',
            'quantity' => '1',
            'unit_cost' => '0',
        ];
    }

    public function removeItem(int $index): void
    {
        Gate::authorize('manage-procurement');

        if (! array_key_exists($index, $this->items)) {
            return;
        }

        unset($this->items[$index]);

        $this->items = array_values($this->items);
    }

    public function adjustQuantity(int $index, int $direction): void
    {
        Gate::authorize('manage-procurement');

        if (! array_key_exists($index, $this->items)) {
            return;
        }

        if (! in_array($direction, [-1, 1], true)) {
            return;
        }

        $current = $this->items[$index]['quantity'] ?? '0';

        if (! is_numeric($current)) {
            $current = '0';
        }

        $quantityMilli = (int) round((float) $current * 1000);
        $quantityMilli += $direction * 1000;
        $quantityMilli = max(0, min(1000000000, $quantityMilli));

        $this->items[$index]['quantity'] = rtrim(
            rtrim(number_format($quantityMilli / 1000, 3, '.', ''), '0'),
            '.'
        );

        $this->resetValidation("items.{$index}.quantity");
    }

    public function adjustUnitCost(int $index, int $direction): void
    {
        Gate::authorize('manage-procurement');

        if (! array_key_exists($index, $this->items)) {
            return;
        }

        if (! in_array($direction, [-1, 1], true)) {
            return;
        }

        $current = $this->items[$index]['unit_cost'] ?? '0';

        if (! is_numeric($current)) {
            $current = '0';
        }

        $unitCost = (int) $current;
        $unitCost += $direction * 1000;
        $unitCost = max(0, min(1000000000, $unitCost));

        $this->items[$index]['unit_cost'] = (string) $unitCost;

        $this->resetValidation("items.{$index}.unit_cost");
    }

    public function adjustDiscount(int $direction): void
    {
        Gate::authorize('manage-procurement');

        if (! in_array($direction, [-1, 1], true)) {
            return;
        }

        $current = is_numeric($this->discount_amount)
            ? (int) $this->discount_amount
            : 0;

        $discount = $current + ($direction * 1000);

        $this->discount_amount = (string) max(
            0,
            min(9000000000000000000, $discount)
        );

        $this->resetValidation('discount_amount');
    }

    public function selectProduct(int $index): void
    {
        Gate::authorize('manage-procurement');

        if (! array_key_exists($index, $this->items)) {
            return;
        }

        $productId = $this->items[$index]['product_id'] ?? null;

        if (! $productId) {
            $this->items[$index]['unit_cost'] = '0';

            return;
        }

        $product = Product::query()
            ->with('unit')
            ->where('is_active', true)
            ->find($productId);

        if (! $product) {
            $this->items[$index]['unit_cost'] = '0';

            return;
        }

        $this->items[$index]['unit_cost'] = (string) $product->purchase_price;
    }

    public function calculateLineSubtotal(string|int|float $quantity, int $unitCost): int
    {
        $quantityMilli = (int) round((float) $quantity * 1000);

        return (int) round(($quantityMilli * $unitCost) / 1000);
    }

    public function getSubtotalProperty(): int
    {
        $subtotal = 0;

        foreach ($this->items as $item) {
            $quantity = $item['quantity'] ?? 0;
            $unitCost = (int) ($item['unit_cost'] ?? 0);

            if (
                is_numeric($quantity)
                && (float) $quantity > 0
                && $unitCost >= 0
            ) {
                $subtotal += $this->calculateLineSubtotal($quantity, $unitCost);
            }
        }

        return $subtotal;
    }

    public function getTotalAmountProperty(): int
    {
        return max(
            0,
            $this->subtotal - (int) $this->discount_amount
        );
    }

    public function save()
    {
        Gate::authorize('manage-procurement');

        $validated = $this->validate();

        $subtotal = 0;
        $preparedItems = [];

        DB::transaction(function () use (&$subtotal, &$preparedItems, $validated) {
            $purchase = Purchase::query()
                ->where('store_id', auth()->user()->store_id)
                ->whereKey($this->purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($purchase->status !== 'draft') {
                throw ValidationException::withMessages([
                    'purchase' => 'Purchase Order hanya dapat diedit selama statusnya Draft.',
                ]);
            }

            if ($purchase->goodsReceipts()->exists()) {
                throw ValidationException::withMessages([
                    'purchase' => 'Purchase Order yang sudah memiliki penerimaan barang tidak dapat diedit.',
                ]);
            }

            $supplier = Supplier::query()
                ->whereKey($validated['supplier_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $supplier) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'Supplier tidak ditemukan atau sudah tidak aktif.',
                ]);
            }

            foreach ($validated['items'] as $index => $item) {
                $product = Product::query()
                    ->with('unit')
                    ->whereKey($item['product_id'])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $product || ! $product->unit) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => 'Produk tidak ditemukan, tidak aktif, atau tidak memiliki satuan.',
                    ]);
                }

                $quantity = (string) $item['quantity'];
                $unitCost = (int) $item['unit_cost'];

                $lineSubtotal = $this->calculateLineSubtotal(
                    $quantity,
                    $unitCost
                );

                if ($lineSubtotal > PHP_INT_MAX - $subtotal) {
                    throw ValidationException::withMessages([
                        'items' => 'Total pembelian terlalu besar.',
                    ]);
                }

                $subtotal += $lineSubtotal;

                $preparedItems[] = [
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

            $discountAmount = (int) $validated['discount_amount'];

            if ($discountAmount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount_amount' => 'Diskon tidak boleh melebihi subtotal pembelian.',
                ]);
            }

            $totalAmount = $subtotal - $discountAmount;

            $purchase->update([
                'supplier_id' => $supplier->id,
                'purchase_date' => $validated['purchase_date'],
                'notes' => filled($validated['notes'] ?? null)
                    ? trim($validated['notes'])
                    : null,
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
            ]);

            $purchase->items()->delete();

            $purchase->items()->createMany($preparedItems);

            $this->purchase = $purchase;
        }, 3);

        session()->flash(
            'success',
            'Purchase Order berhasil diperbarui.'
        );

        return $this->redirectRoute(
            'procurement.purchases.show',
            $this->purchase->id,
            navigate: true
        );
    }

    public function with(): array
    {
        return [
            'purchase' => $this->purchase,
            'suppliers' => Supplier::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),

            'products' => Product::query()
                ->with('unit')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-gray-900">
                Edit Purchase Order
            </h1>

            <p class="mt-1 text-sm text-gray-600">
                Perbarui informasi Purchase Order {{ $this->purchase->purchase_number }}.
            </p>
        </div>

        <a
            href="{{ route('procurement.purchases.show', $this->purchase->id) }}"
            wire:navigate
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
        >
            Kembali ke Detail
        </a>
    </div>

    @if (session('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @error('purchase')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            {{ $message }}
        </div>
    @enderror

    <form wire:submit="save" class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-semibold text-gray-900">
                Informasi Pembelian
            </h2>

            <div class="mt-5 grid grid-cols-1 gap-5 md:grid-cols-2">
                <div>
                    <label for="supplier_id" class="mb-1 block text-sm font-medium text-gray-700">
                        Supplier <span class="text-red-500">*</span>
                    </label>

                    <select
                        id="supplier_id"
                        wire:model="supplier_id"
                        class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">Pilih Supplier</option>

                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}">
                                {{ $supplier->name }}
                            </option>
                        @endforeach
                    </select>

                    @error('supplier_id')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="purchase_date" class="mb-1 block text-sm font-medium text-gray-700">
                        Tanggal Pembelian <span class="text-red-500">*</span>
                    </label>

                    <input
                        id="purchase_date"
                        type="date"
                        wire:model="purchase_date"
                        class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >

                    @error('purchase_date')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="md:col-span-2">
                    <label for="notes" class="mb-1 block text-sm font-medium text-gray-700">
                        Catatan
                    </label>

                    <textarea
                        id="notes"
                        wire:model="notes"
                        rows="3"
                        maxlength="5000"
                        class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                        placeholder="Catatan tambahan untuk pembelian..."
                    ></textarea>

                    @error('notes')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">
                        Item Pembelian
                    </h2>

                    <p class="mt-1 text-sm text-gray-600">
                        Minimal 1 dan maksimal 50 produk.
                    </p>
                </div>

                <button
                    type="button"
                    wire:click="addItem"
                    class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                >
                    Tambah Produk
                </button>
            </div>

            <div class="mt-5 space-y-4">
                @foreach ($items as $index => $item)
                    <div
                        wire:key="purchase-item-{{ $index }}"
                        class="rounded-lg border border-gray-200 p-4"
                    >
                        <div class="mb-4 flex items-center justify-between">
                            <h3 class="text-sm font-semibold text-gray-800">
                                Produk #{{ $index + 1 }}
                            </h3>

                            @if (count($items) > 1)
                                <button
                                    type="button"
                                    wire:click="removeItem({{ $index }})"
                                    class="text-sm font-medium text-red-600 hover:text-red-700"
                                >
                                    Hapus
                                </button>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                            <div class="md:col-span-3">
                                <label class="mb-1 block text-sm font-medium text-gray-700">
                                    Produk <span class="text-red-500">*</span>
                                </label>

                                <select
                                    wire:model="items.{{ $index }}.product_id"
                                    wire:change="selectProduct({{ $index }})"
                                    class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                    <option value="">Pilih Produk</option>

                                    @foreach ($products as $product)
                                        <option value="{{ $product->id }}">
                                            {{ $product->name }} ({{ $product->sku }})
                                        </option>
                                    @endforeach
                                </select>

                                @error("items.{$index}.product_id")
                                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="mb-1 block text-sm font-medium text-gray-700">
                                    Kuantitas <span class="text-red-500">*</span>
                                </label>

                                    <div class="mt-1 flex items-stretch gap-2">
                                        <button
                                            type="button"
                                            wire:click="adjustQuantity({{ $index }}, -1)"
                                            class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                                            aria-label="Kurangi kuantitas"
                                        >
                                            -
                                        </button>

                                        <input
                                            type="number"
                                            min="0.001"
                                            max="1000000"
                                            step="any"
                                            onwheel="this.blur()"
                                            wire:model.live.debounce.300ms="items.{{ $index }}.quantity"
                                            class="[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none w-full min-w-0 rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                                        >

                                        <button
                                            type="button"
                                            wire:click="adjustQuantity({{ $index }}, 1)"
                                            class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                                            aria-label="Tambah kuantitas"
                                        >
                                            +
                                        </button>
                                    </div>

                                @error("items.{$index}.quantity")
                                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="mb-1 block text-sm font-medium text-gray-700">
                                    Harga Beli Satuan (Rp)
                                </label>

                                    <div class="mt-1 flex items-stretch gap-2">
                                        <button
                                            type="button"
                                            wire:click="adjustUnitCost({{ $index }}, -1)"
                                            class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                                            aria-label="Kurangi harga beli"
                                        >
                                            −
                                        </button>

                                        <input
                                            type="number"
                                            min="0"
                                            max="1000000000"
                                            step="1"
                                            wire:model.live.debounce.300ms="items.{{ $index }}.unit_cost"
                                            class="[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none w-full min-w-0 rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                                        >

                                        <button
                                            type="button"
                                            wire:click="adjustUnitCost({{ $index }}, 1)"
                                            class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                                            aria-label="Tambah harga beli"
                                        >
                                            +
                                        </button>
                                    </div>

                                @error("items.{$index}.unit_cost")
                                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="mb-1 block text-sm font-medium text-gray-700">
                                    Subtotal
                                </label>

                                <div class="rounded-lg bg-gray-50 px-3 py-2 text-sm font-medium text-gray-800">
                                    Rp {{ number_format(
                                        $this->calculateLineSubtotal(
                                            $item['quantity'] ?? 0,
                                            (int) ($item['unit_cost'] ?? 0)
                                        ),
                                        0,
                                        ',',
                                        '.'
                                    ) }}
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            @error('items')
                <p class="mt-3 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-semibold text-gray-900">
                Ringkasan Pembelian
            </h2>

            <div class="mt-5 max-w-md space-y-4">
                <div class="flex items-center justify-between text-sm">
                    <span class="text-gray-600">Subtotal</span>

                    <span class="font-medium text-gray-900">
                        Rp {{ number_format($this->subtotal, 0, ',', '.') }}
                    </span>
                </div>

                <div>
                    <label for="discount_amount" class="mb-1 block text-sm font-medium text-gray-700">
                        Diskon (Rp)
                    </label>

                        <div class="mt-1 flex items-stretch gap-2">
                            <button
                                type="button"
                                wire:click="adjustDiscount(-1)"
                                class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                                aria-label="Kurangi diskon"
                            >
                                -
                            </button>

                            <input
                                id="discount_amount"
                                type="number"
                                min="0"
                                max="9000000000000000000"
                                step="1"
                                wire:model.live="discount_amount"
                                class="[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none w-full min-w-0 rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >

                            <button
                                type="button"
                                wire:click="adjustDiscount(1)"
                                class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                                aria-label="Tambah diskon"
                            >
                                +
                            </button>
                        </div>

                    @if (is_numeric($discount_amount) && (int) $discount_amount > $this->subtotal)
                        <p class="mt-1 text-sm text-red-600">
                            Diskon tidak boleh melebihi subtotal pembelian.
                        </p>
                    @else
                        @error('discount_amount')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    @endif
                </div>

                <div class="flex items-center justify-between border-t border-gray-200 pt-4">
                    <span class="font-semibold text-gray-900">Total Pembelian</span>

                    <span class="text-lg font-bold {{ is_numeric($discount_amount) && (int) $discount_amount > $this->subtotal ? 'text-red-600' : 'text-indigo-600' }}">
                        @if (is_numeric($discount_amount) && (int) $discount_amount > $this->subtotal)
                            Tidak valid
                        @else
                            Rp {{ number_format($this->totalAmount, 0, ',', '.') }}
                        @endif
                    </span>
                </div>
            </div>
        </div>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
            <a
                href="{{ route('procurement.purchases.show', $purchase->id) }}"
                wire:navigate
                class="inline-flex items-center justify-center rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
            >
                Batal
            </a>

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="save"
                class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
            >
                <span wire:loading.remove wire:target="save">
                    Simpan Perubahan
                </span>

                <span wire:loading wire:target="save">
                    Menyimpan...
                </span>
            </button>
        </div>
    </form>
</div>
