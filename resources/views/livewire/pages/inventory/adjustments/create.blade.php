<?php

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\NumberFormatter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component {
    private const MAX_QUANTITY_MILLI = 99_999_999_999_999;

    public ?string $productId = null;

    public string $adjustmentType = 'adjustment_in';

    public string $quantity = '';

    public string $notes = '';

    public function mount(): void
    {
        Gate::authorize('manage-inventory');
    }

    protected function rules(): array
    {
        return [
            'productId' => [
                'required',
                'integer',
                Rule::exists('products', 'id')
                    ->where('is_active', true),
            ],
            'adjustmentType' => [
                'required',
                Rule::in(['adjustment_in', 'adjustment_out']),
            ],
            'quantity' => [
                'required',
                'numeric',
                'gt:0',
                'regex:/^\d{1,11}(?:\.\d{1,3})?$/',
            ],
            'notes' => [
                'required',
                'string',
                'max:5000',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'productId.required' => 'Please select a product.',
            'productId.exists' => 'The selected product is unavailable.',
            'adjustmentType.required' => 'Please select an adjustment type.',
            'adjustmentType.in' => 'The selected adjustment type is invalid.',
            'quantity.required' => 'Quantity is required.',
            'quantity.numeric' => 'Quantity must be a valid number.',
            'quantity.gt' => 'Quantity must be greater than zero.',
            'quantity.regex' => 'Quantity must have up to 11 integer digits and 3 decimal digits.',
            'notes.required' => 'Adjustment reason is required.',
            'notes.max' => 'Adjustment reason cannot exceed 5000 characters.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'productId' => 'product',
            'adjustmentType' => 'adjustment type',
            'quantity' => 'quantity',
            'notes' => 'reason',
        ];
    }

    public function getProductsProperty()
    {
        return Product::query()
            ->with('unit')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'unit_id']);
    }

    public function getSelectedProductProperty(): ?Product
    {
        if (! $this->productId) {
            return null;
        }

        return Product::query()
            ->with('unit')
            ->where('is_active', true)
            ->find($this->productId);
    }

    public function currentStock(): string
    {
        if (! $this->productId) {
            return '0';
        }

        $stock = InventoryStock::query()
            ->where('store_id', auth()->user()->store_id)
            ->where('product_id', $this->productId)
            ->first();

        return NumberFormatter::quantity($stock?->quantity ?? 0);
    }

    private function quantityToMilli(string $quantity): int
    {
        $parts = explode('.', $quantity, 2);

        $whole = (int) $parts[0];

        $fraction = str_pad(
            $parts[1] ?? '',
            3,
            '0',
        );

        return ($whole * 1000) + (int) substr($fraction, 0, 3);
    }

    private function milliToDecimal(int $quantity): string
    {
        $whole = intdiv($quantity, 1000);
        $fraction = $quantity % 1000;

        return $whole . '.' . str_pad(
            (string) $fraction,
            3,
            '0',
            STR_PAD_LEFT,
        );
    }

    public function save(): void
    {
        Gate::authorize('manage-inventory');

        /*
         * Accept comma or dot as the decimal separator.
         * Example: 1,5 becomes 1.5.
         */
        $this->quantity = str_replace(
            ',',
            '.',
            trim($this->quantity),
        );

        $validated = $this->validate();

        $storeId = auth()->user()->store_id;
        $userId = auth()->id();

        $quantityMilli = $this->quantityToMilli(
            $validated['quantity'],
        );

        if ($quantityMilli <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be greater than zero.',
            ]);
        }

        DB::transaction(function () use (
            $validated,
            $storeId,
            $userId,
            $quantityMilli,
        ): void {
            /*
             * Lock the product first.
             * This serializes stock-row creation for the same product.
             */
            $product = Product::query()
                ->whereKey($validated['productId'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $product) {
                throw ValidationException::withMessages([
                    'productId' => 'The selected product is unavailable.',
                ]);
            }

            /*
             * Lock the inventory record belonging to the current store.
             */
            $stock = InventoryStock::query()
                ->where('store_id', $storeId)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            $stockBeforeMilli = $stock
                ? $this->quantityToMilli((string) $stock->quantity)
                : 0;

            if ($validated['adjustmentType'] === 'adjustment_in') {
                $stockAfterMilli = $stockBeforeMilli + $quantityMilli;
            } else {
                if ($quantityMilli > $stockBeforeMilli) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Insufficient stock. Stock cannot become negative.',
                    ]);
                }

                $stockAfterMilli = $stockBeforeMilli - $quantityMilli;
            }

            /*
             * Protect the DECIMAL(14,3) database column limit.
             */
            if ($stockAfterMilli > self::MAX_QUANTITY_MILLI) {
                throw ValidationException::withMessages([
                    'quantity' => 'The resulting stock exceeds the maximum allowed quantity.',
                ]);
            }

            /*
             * Stock In can create a missing inventory record.
             * Stock Out with no record is rejected above.
             */
            if (! $stock) {
                $stock = InventoryStock::create([
                    'store_id' => $storeId,
                    'product_id' => $product->id,
                    'quantity' => '0.000',
                    'average_cost' => 0,
                ]);
            }

            /*
             * Manual adjustment does not change average acquisition cost.
             */
            $stock->quantity = $this->milliToDecimal(
                $stockAfterMilli,
            );

            $stock->save();

            /*
             * Record one append-only stock movement.
             */
            StockMovement::create([
                'store_id' => $storeId,
                'product_id' => $product->id,
                'user_id' => $userId,
                'movement_type' => $validated['adjustmentType'],
                'quantity' => $this->milliToDecimal($quantityMilli),
                'stock_before' => $this->milliToDecimal($stockBeforeMilli),
                'stock_after' => $this->milliToDecimal($stockAfterMilli),
                'reference_type' => null,
                'reference_id' => null,
                'notes' => trim($validated['notes']),
            ]);
        }, 3);

        session()->flash(
            'status',
            'Stock adjustment has been recorded successfully.',
        );

        $this->reset([
            'quantity',
            'notes',
        ]);

        $this->adjustmentType = 'adjustment_in';
    }
};
?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Stock Adjustment
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Manually increase or decrease product stock and record the reason.
        </p>
    </div>

    {{-- Success Message --}}
    @if (session('status'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('status') }}
        </div>
    @endif

    <form wire:submit="save" class="space-y-6">

        {{-- Product Information --}}
        <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

            <div class="mb-5">
                <h3 class="text-lg font-semibold text-gray-900">
                    Product Information
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    Select the product whose inventory needs adjustment.
                </p>
            </div>

            <div>
                <label
                    for="productId"
                    class="block text-sm font-medium text-gray-700"
                >
                    Product <span class="text-red-500">*</span>
                </label>

                <select
                    id="productId"
                    wire:model.live="productId"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">
                        Select a product
                    </option>

                    @foreach ($this->products as $product)
                        <option value="{{ $product->id }}">
                            {{ $product->name }} ({{ $product->sku }})
                        </option>
                    @endforeach
                </select>

                <x-input-error
                    :messages="$errors->get('productId')"
                    class="mt-2"
                />
            </div>

            @if ($this->selectedProduct)
                <div class="mt-5 rounded-lg border border-gray-200 bg-gray-50 p-4">

                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

                        <div>
                            <p class="text-base font-semibold text-gray-900">
                                {{ $this->selectedProduct->name }}
                            </p>

                            <p class="mt-1 text-sm text-gray-500">
                                SKU: {{ $this->selectedProduct->sku }}
                            </p>

                            <p class="mt-1 text-sm text-gray-500">
                                Unit:
                                {{ $this->selectedProduct->unit?->name ?? 'N/A' }}

                                @if ($this->selectedProduct->unit?->abbreviation)
                                    ({{ $this->selectedProduct->unit->abbreviation }})
                                @endif
                            </p>
                        </div>

                        <div class="rounded-lg border border-gray-200 bg-white px-4 py-3 sm:min-w-44">
                            <p class="text-xs font-medium text-gray-500">
                                Current Stock
                            </p>

                            <p class="mt-1 text-xl font-semibold text-gray-900">
                                {{ $this->currentStock() }}
                            </p>

                            <p class="mt-1 text-xs text-gray-500">
                                {{ $this->selectedProduct->unit?->abbreviation ?? 'Units' }}
                            </p>
                        </div>

                    </div>

                </div>
            @endif

        </section>

        {{-- Adjustment Information --}}
        <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

            <div class="mb-5">
                <h3 class="text-lg font-semibold text-gray-900">
                    Adjustment Information
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    Enter the adjustment type, quantity, and reason.
                </p>
            </div>

            <div class="space-y-5">

                {{-- Adjustment Type --}}
                <div>
                    <label
                        for="adjustmentType"
                        class="block text-sm font-medium text-gray-700"
                    >
                        Adjustment Type <span class="text-red-500">*</span>
                    </label>

                    <select
                        id="adjustmentType"
                        wire:model="adjustmentType"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="adjustment_in">
                            Stock In - Increase Stock
                        </option>

                        <option value="adjustment_out">
                            Stock Out - Decrease Stock
                        </option>
                    </select>

                    <x-input-error
                        :messages="$errors->get('adjustmentType')"
                        class="mt-2"
                    />
                </div>

                {{-- Quantity --}}
                <div>
                    <label
                        for="quantity"
                        class="block text-sm font-medium text-gray-700"
                    >
                        Quantity <span class="text-red-500">*</span>
                    </label>

                    <input
                        id="quantity"
                        type="text"
                        inputmode="decimal"
                        wire:model="quantity"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        placeholder="Example: 5 or 1.5"
                        autocomplete="off"
                    >

                    <p class="mt-1 text-xs text-gray-500">
                        Up to 3 decimal places. Example: 5, 1.5, 1,25, or 0.125.
                    </p>

                    <x-input-error
                        :messages="$errors->get('quantity')"
                        class="mt-2"
                    />
                </div>

                {{-- Adjustment Reason --}}
                <div>
                    <label
                        for="notes"
                        class="block text-sm font-medium text-gray-700"
                    >
                        Adjustment Reason <span class="text-red-500">*</span>
                    </label>

                    <textarea
                        id="notes"
                        wire:model="notes"
                        rows="4"
                        maxlength="5000"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        placeholder="Explain why this stock adjustment is necessary..."
                    ></textarea>

                    <x-input-error
                        :messages="$errors->get('notes')"
                        class="mt-2"
                    />
                </div>

            </div>

        </section>

        {{-- Actions --}}
        <div class="flex flex-wrap justify-end gap-3">

            <a
                href="{{ route('inventory.index') }}"
                wire:navigate
                class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50"
            >
                Cancel
            </a>

            <x-primary-button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="save"
            >
                <span wire:loading.remove wire:target="save">
                    Save Adjustment
                </span>

                <span wire:loading wire:target="save">
                    Processing...
                </span>
            </x-primary-button>

        </div>

    </form>

</div>
