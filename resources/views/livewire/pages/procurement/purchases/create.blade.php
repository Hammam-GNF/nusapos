<?php

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public string $supplier_id = '';

    public string $purchase_date = '';

    public string $notes = '';

    public string $discount_amount = '0';

    public array $items = [];

    public function mount(): void
    {
        Gate::authorize('manage-procurement');

        $this->purchase_date = now()->toDateString();

        $this->items = [
            [
                'product_id' => '',
                'quantity' => '1',
                'unit_cost' => '0',
            ],
        ];
    }

    protected function rules(): array
    {
        return [
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('suppliers', 'id')
                    ->where('is_active', true),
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
                Rule::exists('products', 'id')
                    ->where('is_active', true),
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

    protected function messages(): array
    {
        return [
            'supplier_id.required' => 'Please select a supplier.',
            'supplier_id.integer' => 'The selected supplier is invalid.',
            'supplier_id.exists' => 'The supplier was not found or is inactive.',

            'purchase_date.required' => 'The purchase date is required.',
            'purchase_date.date_format' => 'The purchase date format is invalid.',

            'notes.string' => 'Notes must be text.',
            'notes.max' => 'Notes may not exceed 5,000 characters.',

            'discount_amount.required' => 'The discount is required. Enter 0 if there is no discount.',
            'discount_amount.integer' => 'The discount must be a whole number.',
            'discount_amount.min' => 'The discount must not be less than 0.',
            'discount_amount.max' => 'The discount amount is too large.',

            'items.required' => 'A purchase order must contain at least one product.',
            'items.array' => 'The product list format is invalid.',
            'items.min' => 'A purchase order must contain at least one product.',
            'items.max' => 'A purchase order may contain a maximum of 50 products.',

            'items.*.product_id.required' => 'Please select a product.',
            'items.*.product_id.integer' => 'The selected product is invalid.',
            'items.*.product_id.distinct' => 'The same product cannot be added more than once.',
            'items.*.product_id.exists' => 'The product was not found or is inactive.',

            'items.*.quantity.required' => 'The product quantity is required.',
            'items.*.quantity.numeric' => 'The quantity must be a number.',
            'items.*.quantity.gt' => 'The quantity must be greater than 0.',
            'items.*.quantity.max' => 'The quantity is too large.',
            'items.*.quantity.decimal' => 'The quantity may have up to three decimal places.',

            'items.*.unit_cost.required' => 'The unit cost is required.',
            'items.*.unit_cost.integer' => 'The unit cost must be a whole number.',
            'items.*.unit_cost.min' => 'The unit cost must not be less than 0.',
            'items.*.unit_cost.max' => 'The unit cost is too large.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'supplier_id' => 'supplier',
            'purchase_date' => 'purchase date',
            'notes' => 'notes',
            'discount_amount' => 'discount',
            'items' => 'product list',
            'items.*.product_id' => 'product',
            'items.*.quantity' => 'quantity',
            'items.*.unit_cost' => 'unit cost',
        ];
    }

    /**
     * Add a new product row.
     */
    public function addItem(): void
    {
        Gate::authorize('manage-procurement');

        if (count($this->items) >= 50) {
            return;
        }

        $this->items[] = [
            'product_id' => '',
            'quantity' => '1',
            'unit_cost' => '0',
        ];
    }

    /**
     * Remove a product row.
     */
    public function removeItem(int $index): void
    {
        Gate::authorize('manage-procurement');

        if (! array_key_exists($index, $this->items)) {
            return;
        }

        if (count($this->items) <= 1) {
            return;
        }

        unset($this->items[$index]);

        $this->items = array_values($this->items);

        $this->resetValidation();
    }

    /**
     * Adjust product quantity.
     */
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

        $this->resetValidation();
    }

    /**
     * Adjust product unit cost.
     */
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

        $this->resetValidation();
    }

    /**
     * Adjust purchase discount.
     */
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

        $this->resetValidation();
    }

    /**
     * Load the selected product's default purchase price.
     */
    public function selectProduct(int $index, string $productId): void
    {
        Gate::authorize('manage-procurement');

        if (! array_key_exists($index, $this->items)) {
            return;
        }

        if ($productId === '') {
            $this->items[$index]['product_id'] = '';
            $this->items[$index]['unit_cost'] = '0';

            return;
        }

        $product = Product::query()
            ->with('unit')
            ->where('is_active', true)
            ->findOrFail($productId);

        $this->items[$index]['product_id'] = (string) $product->id;
        $this->items[$index]['unit_cost'] = (string) $product->purchase_price;

        $this->resetValidation();
    }

    /**
     * Calculate a line subtotal using integer arithmetic.
     */
    private function calculateLineSubtotal(
        string $quantity,
        int $unitCost
    ): int {
        $formattedQuantity = number_format(
            (float) $quantity,
            3,
            '.',
            ''
        );

        [$whole, $fraction] = array_pad(
            explode('.', $formattedQuantity),
            2,
            '000'
        );

        $quantityMilli = ((int) $whole * 1000)
            + (int) str_pad($fraction, 3, '0');

        return intdiv(
            ($quantityMilli * $unitCost) + 500,
            1000
        );
    }

    /**
     * Calculate purchase subtotal.
     */
    public function getSubtotalProperty(): int
    {
        $subtotal = 0;

        foreach ($this->items as $item) {
            $quantity = $item['quantity'] ?? '';
            $unitCost = $item['unit_cost'] ?? '';

            if (
                ! is_numeric($quantity)
                || ! is_numeric($unitCost)
                || (float) $quantity <= 0
                || (int) $unitCost < 0
                || (float) $quantity > 1000000
                || (int) $unitCost > 1000000000
            ) {
                continue;
            }

            $subtotal += $this->calculateLineSubtotal(
                (string) $quantity,
                (int) $unitCost
            );
        }

        return $subtotal;
    }

    /**
     * Calculate final purchase total.
     */
    public function getTotalAmountProperty(): int
    {
        $discount = is_numeric($this->discount_amount)
            ? max(0, (int) $this->discount_amount)
            : 0;

        return max(0, $this->subtotal - $discount);
    }

    /**
     * Save purchase order and its items.
     */
    public function save(): void
    {
        Gate::authorize('manage-procurement');

        $validated = $this->validate();

        $storeId = auth()->user()->store_id;
        $userId = auth()->id();

        $purchase = DB::transaction(function () use (
            $validated,
            $storeId,
            $userId
        ) {
            $supplier = Supplier::query()
                ->whereKey($validated['supplier_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $supplier) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'The supplier was not found or is inactive.',
                ]);
            }

            $subtotal = 0;
            $purchaseItems = [];

            foreach ($validated['items'] as $item) {
                $product = Product::query()
                    ->with('unit')
                    ->whereKey($item['product_id'])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $product || ! $product->unit) {
                    throw ValidationException::withMessages([
                        'items' => 'One of the products was not found, is inactive, or has no unit.',
                    ]);
                }

                $unitCost = (int) $item['unit_cost'];

                $lineSubtotal = $this->calculateLineSubtotal(
                    (string) $item['quantity'],
                    $unitCost
                );

                if ($lineSubtotal > PHP_INT_MAX - $subtotal) {
                    throw ValidationException::withMessages([
                        'items' => 'The purchase total is too large. Reduce the quantity or unit cost.',
                    ]);
                }

                $subtotal += $lineSubtotal;

                $purchaseItems[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'unit_name' => $product->unit->name,
                    'unit_abbreviation' => $product->unit->abbreviation,
                    'quantity' => $item['quantity'],
                    'unit_cost' => $unitCost,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $discountAmount = (int) $validated['discount_amount'];

            if ($discountAmount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount_amount' => 'The discount cannot exceed the subtotal.',
                ]);
            }

            $purchase = Purchase::create([
                'store_id' => $storeId,
                'supplier_id' => $supplier->id,
                'user_id' => $userId,
                'purchase_number' => 'PO-'
                    .now()->format('Ymd')
                    .'-'
                    .Str::ulid(),
                'purchase_date' => $validated['purchase_date'],
                'status' => 'draft',
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'total_amount' => $subtotal - $discountAmount,
                'notes' => filled($validated['notes'])
                    ? trim($validated['notes'])
                    : null,
            ]);

            foreach ($purchaseItems as $item) {
                $purchase->items()->create($item);
            }

            return $purchase;
        }, 3);

        session()->flash(
            'success',
            'Purchase order created successfully.'
        );

        $this->redirectRoute(
            'procurement.purchases.show',
            ['purchase' => $purchase->id],
            navigate: true
        );
    }

    /**
     * Get active suppliers and products.
     */
    public function with(): array
    {
        return [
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

    {{-- Page Heading --}}
    <div>
        <a
            href="{{ route('procurement.purchases.index') }}"
            wire:navigate
            class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
        >
            &larr; Back to Purchase Orders
        </a>

        <h2 class="mt-2 text-2xl font-semibold text-gray-900">
            Create Purchase Order
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Create a new purchase order from your supplier.
        </p>
    </div>

    {{-- Purchase Information --}}
    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Purchase Information
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Enter general purchase order information.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

            {{-- Supplier --}}
            <div>
                <label for="supplier_id" class="block text-sm font-medium text-gray-700">
                    Supplier <span class="text-red-500">*</span>
                </label>

                <select
                    wire:model="supplier_id"
                    id="supplier_id"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">Select Supplier</option>

                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}">
                            {{ $supplier->name }}
                        </option>
                    @endforeach
                </select>

                <x-input-error
                    :messages="$errors->get('supplier_id')"
                    class="mt-2"
                />
            </div>

            {{-- Purchase Date --}}
            <div>
                <label for="purchase_date" class="block text-sm font-medium text-gray-700">
                    Purchase Date <span class="text-red-500">*</span>
                </label>

                <input
                    wire:model="purchase_date"
                    id="purchase_date"
                    type="date"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >

                <x-input-error
                    :messages="$errors->get('purchase_date')"
                    class="mt-2"
                />
            </div>

            {{-- Notes --}}
            <div class="sm:col-span-2">
                <label for="notes" class="block text-sm font-medium text-gray-700">
                    Notes
                </label>

                <textarea
                    wire:model="notes"
                    id="notes"
                    rows="3"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    placeholder="Additional purchase information..."
                ></textarea>

                <x-input-error
                    :messages="$errors->get('notes')"
                    class="mt-2"
                />
            </div>

        </div>

    </section>

    {{-- Purchase Items --}}
    <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="flex flex-col gap-3 border-b border-gray-200 p-5 sm:flex-row sm:items-center sm:justify-between">

            <div>
                <h3 class="text-lg font-semibold text-gray-900">
                    Purchase Items
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    Select products and enter purchase quantities.
                </p>
            </div>

            <x-primary-button
                type="button"
                wire:click="addItem"
                wire:loading.attr="disabled"
                wire:target="addItem"
            >
                + Add Product
            </x-primary-button>

        </div>

        <div class="space-y-5 p-5">

            @foreach ($items as $index => $item)
                <div
                    wire:key="purchase-item-row-{{ $index }}"
                    class="rounded-lg border border-gray-200 p-4"
                >

                    <div class="mb-4 flex items-center justify-between">
                        <h4 class="text-sm font-semibold text-gray-900">
                            Product #{{ $index + 1 }}
                        </h4>

                        @if (count($items) > 1)
                            <button
                                type="button"
                                wire:click="removeItem({{ $index }})"
                                class="text-sm font-medium text-red-600 hover:text-red-800"
                            >
                                Remove
                            </button>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-4">

                        {{-- Product --}}
                        <div class="md:col-span-2">
                            <label
                                for="product-{{ $index }}"
                                class="block text-sm font-medium text-gray-700"
                            >
                                Product <span class="text-red-500">*</span>
                            </label>

                            <select
                                wire:change="selectProduct({{ $index }}, $event.target.value)"
                                id="product-{{ $index }}"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                <option value="">Select Product</option>

                                @foreach ($products as $product)
                                    <option
                                        value="{{ $product->id }}"
                                        @selected((string) ($item['product_id'] ?? '') === (string) $product->id)
                                    >
                                        {{ $product->name }} --- {{ $product->sku }}
                                    </option>
                                @endforeach
                            </select>

                            @if ($item['product_id'] ?? false)
                                @php
                                    $selectedProduct = $products->firstWhere(
                                        'id',
                                        (int) $item['product_id']
                                    );
                                @endphp

                                @if ($selectedProduct)
                                    <p class="mt-1 text-xs text-gray-500">
                                        Unit:
                                        {{ $selectedProduct->unit->name }}
                                        ({{ $selectedProduct->unit->abbreviation }})
                                    </p>
                                @endif
                            @endif

                            <x-input-error
                                :messages="$errors->get('items.'.$index.'.product_id')"
                                class="mt-2"
                            />
                        </div>

                        {{-- Quantity --}}
                        <div>
                            <label
                                for="quantity-{{ $index }}"
                                class="block text-sm font-medium text-gray-700"
                            >
                                Quantity <span class="text-red-500">*</span>
                            </label>

                                <div class="mt-1 flex items-stretch gap-2">
                                    <button
                                        type="button"
                                        wire:click="adjustQuantity({{ $index }}, -1)"
                                        class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                                        aria-label="Decrease quantity"
                                    >
                                        -
                                    </button>

                                    <input
                                        wire:model.blur="items.{{ $index }}.quantity"
                                        id="quantity-{{ $index }}"
                                        type="number"
                                        min="0.001"
                                        max="1000000"
                                        step="any"
                                        onwheel="this.blur()"
                                        placeholder="Contoh: 1 atau 1.5"
                                        class="[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none block min-w-0 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                    >

                                    <button
                                        type="button"
                                        wire:click="adjustQuantity({{ $index }}, 1)"
                                        class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                                        aria-label="Increase quantity"
                                    >
                                        +
                                    </button>
                                </div>

                            <x-input-error
                                :messages="$errors->get('items.'.$index.'.quantity')"
                                class="mt-2"
                            />
                        </div>

                        {{-- Unit Cost --}}
                        <div>
                            <label
                                for="unit-cost-{{ $index }}"
                                class="block text-sm font-medium text-gray-700"
                            >
                                Unit Cost (Rp) <span class="text-red-500">*</span>
                            </label>

                                <div class="mt-1 flex items-stretch gap-2">
                                    <button
                                        type="button"
                                        wire:click="adjustUnitCost({{ $index }}, -1)"
                                        class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                                        aria-label="Decrease unit cost"
                                    >
                                        −
                                    </button>

                                    <input
                                        wire:model.blur="items.{{ $index }}.unit_cost"
                                        id="unit-cost-{{ $index }}"
                                        type="number"
                                        min="0"
                                        max="1000000000"
                                        step="1"
                                        class="block min-w-0 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                    >

                                    <button
                                        type="button"
                                        wire:click="adjustUnitCost({{ $index }}, 1)"
                                        class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                                        aria-label="Increase unit cost"
                                    >
                                        +
                                    </button>
                                </div>

                            <x-input-error
                                :messages="$errors->get('items.'.$index.'.unit_cost')"
                                class="mt-2"
                            />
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

    {{-- Purchase Summary --}}
    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Purchase Summary
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Review purchase totals before saving.
            </p>
        </div>

        <div class="ml-auto max-w-md space-y-4">

            {{-- Subtotal --}}
            <div class="flex justify-between gap-4 text-sm">
                <span class="text-gray-500">
                    Subtotal
                </span>

                <span class="font-medium text-gray-900">
                    Rp {{ number_format($this->subtotal, 0, ',', '.') }}
                </span>
            </div>

            {{-- Discount --}}
            <div>
                <label for="discount_amount" class="block text-sm font-medium text-gray-700">
                    Discount (Rp)
                </label>

                    <div class="mt-1 flex items-stretch gap-2">
                        <button
                            type="button"
                            wire:click="adjustDiscount(-1)"
                            class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                            aria-label="Decrease discount"
                        >
                            -
                        </button>

                        <input
                            wire:model.blur="discount_amount"
                            id="discount_amount"
                            type="number"
                            min="0"
                            max="9000000000000000000"
                            step="1"
                            class="block min-w-0 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >

                        <button
                            type="button"
                            wire:click="adjustDiscount(1)"
                            class="inline-flex w-10 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 hover:bg-gray-100"
                            aria-label="Increase discount"
                        >
                            +
                        </button>
                    </div>

                <x-input-error
                    :messages="$errors->get('discount_amount')"
                    class="mt-2"
                />
            </div>

            {{-- Total --}}
            <div class="flex justify-between gap-4 border-t border-gray-200 pt-4">
                <span class="text-base font-semibold text-gray-900">
                    Total Amount
                </span>

                <span class="text-xl font-bold text-indigo-600">
                    Rp {{ number_format($this->totalAmount, 0, ',', '.') }}
                </span>
            </div>

        </div>

    </section>

    {{-- Actions --}}
    <div class="flex flex-wrap justify-end gap-3">

        <a
            href="{{ route('procurement.purchases.index') }}"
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
                Save Purchase Order
            </span>

            <span wire:loading wire:target="save">
                Saving...
            </span>
        </x-primary-button>

    </div>

</div>
