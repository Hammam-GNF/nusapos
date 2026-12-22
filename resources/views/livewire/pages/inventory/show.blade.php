<?php

use App\Models\InventoryStock;
use App\Models\Product;
use App\Support\NumberFormatter;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public Product $product;

    public ?InventoryStock $inventoryStock = null;

    /**
     * Load active product and its inventory for the authenticated user's store.
     */
    public function mount(Product $product): void
    {
        $this->loadProduct($product->id);
    }

    /**
     * Load product information and store-specific inventory.
     */
    private function loadProduct(int $productId): void
    {
        $this->product = Product::query()
            ->where('is_active', true)
            ->with([
                'category',
                'brand',
                'unit',
            ])
            ->findOrFail($productId);

        $this->inventoryStock = InventoryStock::query()
            ->where('store_id', auth()->user()->store_id)
            ->where('product_id', $this->product->id)
            ->first();
    }

    /**
     * Get the current stock quantity.
     */
    public function getQuantityProperty(): float
    {
        return (float) ($this->inventoryStock?->quantity ?? 0);
    }

    /**
     * Get the current weighted average cost.
     */
    public function getAverageCostProperty(): int
    {
        return (int) ($this->inventoryStock?->average_cost ?? 0);
    }

    /**
     * Get the current inventory value.
     */
    public function getInventoryValueProperty(): float
    {
        return $this->quantity * $this->averageCost;
    }

    /**
     * Get stock availability label.
     */
    public function getStockStatusProperty(): string
    {
        return $this->quantity > 0
            ? 'In Stock'
            : 'Out of Stock';
    }

    /**
     * Get stock availability styling.
     */
    public function getStockStatusClassesProperty(): string
    {
        return $this->quantity > 0
            ? 'bg-green-100 text-green-700'
            : 'bg-red-100 text-red-700';
    }

    /**
     * Render inventory stock details.
     */
    public function with(): array
    {
        return [
            'product' => $this->product,
            'inventoryStock' => $this->inventoryStock,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <a
                href="{{ route('inventory.index') }}"
                wire:navigate
                class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
            >
                &larr; Back to Inventory
            </a>

            <h2 class="mt-2 text-2xl font-semibold text-gray-900">
                Stock Details
            </h2>

            <p class="mt-1 text-sm text-gray-600">
                Detailed inventory information for this product.
            </p>
        </div>

        <span class="inline-flex w-fit items-center rounded-full px-3 py-1 text-sm font-medium {{ $this->stockStatusClasses }}">
            {{ $this->stockStatus }}
        </span>

    </div>

    {{-- Product Information --}}
    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

        <div class="flex flex-col gap-5 sm:flex-row">

            {{-- Product Image --}}
            <div class="shrink-0">

                @if ($product->image)
                    <img
                        src="{{ Storage::disk('public')->url($product->image) }}"
                        alt="{{ $product->name }}"
                        class="h-28 w-28 rounded-xl border border-gray-200 object-cover"
                    >
                @else
                    <div class="flex h-28 w-28 items-center justify-center rounded-xl border border-gray-200 bg-gray-50 text-sm font-medium text-gray-400">
                        No Image
                    </div>
                @endif

            </div>

            {{-- Product Identity --}}
            <div class="min-w-0 flex-1">

                <h3 class="text-xl font-semibold text-gray-900">
                    {{ $product->name }}
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    {{ $product->description ?: 'No product description available.' }}
                </p>

                <dl class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">
                            SKU
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $product->sku }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">
                            Barcode
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $product->barcode ?: 'Not Available' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">
                            Category
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $product->category?->name ?? 'Uncategorized' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">
                            Brand
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $product->brand?->name ?? 'No Brand' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">
                            Unit
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $product->unit?->name ?? 'Not Available' }}
                            @if ($product->unit?->abbreviation)
                                ({{ $product->unit->abbreviation }})
                            @endif
                        </dd>
                    </div>

                </dl>

            </div>

        </div>

    </section>

    {{-- Inventory Summary --}}
    <section>

        <div class="mb-4">
            <h3 class="text-lg font-semibold text-gray-900">
                Inventory Summary
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Current stock balance and estimated inventory value in your store.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">

            {{-- Current Quantity --}}
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">

                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-gray-500">
                        Current Quantity
                    </p>

                    <div class="rounded-lg bg-indigo-50 p-2 text-indigo-600">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9ZM12 12l8-4.5M12 12v9m0-9L4 7.5"
                            />
                        </svg>
                    </div>
                </div>

                <p class="mt-3 text-2xl font-semibold text-gray-900">
                    {{ NumberFormatter::quantity($this->quantity) }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    {{ $product->unit?->name ?? 'Units' }}
                </p>

            </div>

            {{-- Average Cost --}}
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">

                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-gray-500">
                        Average Cost
                    </p>

                    <div class="rounded-lg bg-blue-50 p-2 text-blue-600">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M12 6v12m4-9H9.5a2.5 2.5 0 0 0 0 5h5a2.5 2.5 0 0 1 0 5H8"
                            />
                        </svg>
                    </div>
                </div>

                <p class="mt-3 break-words text-2xl font-semibold text-gray-900">
                    Rp {{ number_format($this->averageCost, 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Weighted average acquisition cost
                </p>

            </div>

            {{-- Inventory Value --}}
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">

                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-gray-500">
                        Inventory Value
                    </p>

                    <div class="rounded-lg bg-green-50 p-2 text-green-600">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M12 6v12m4-9H9.5a2.5 2.5 0 0 0 0 5h5a2.5 2.5 0 0 1 0 5H8"
                            />
                        </svg>
                    </div>
                </div>

                <p class="mt-3 break-words text-2xl font-semibold text-gray-900">
                    Rp {{ number_format($this->inventoryValue, 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Quantity multiplied by average cost
                </p>

            </div>

        </div>

    </section>

    {{-- Stock Information --}}
    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Stock Information
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Additional information about the current stock record.
            </p>
        </div>

        @if ($inventoryStock)

            <dl class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                <div>
                    <dt class="text-sm text-gray-500">
                        Stock Record ID
                    </dt>

                    <dd class="mt-1 text-sm font-medium text-gray-900">
                        #{{ $inventoryStock->id }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-gray-500">
                        Stock Status
                    </dt>

                    <dd class="mt-1">
                        <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium {{ $this->stockStatusClasses }}">
                            {{ $this->stockStatus }}
                        </span>
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-gray-500">
                        Last Updated
                    </dt>

                    <dd class="mt-1 text-sm font-medium text-gray-900">
                        {{ $inventoryStock->updated_at?->format('d M Y, H:i') ?? 'Not Available' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-gray-500">
                        Created At
                    </dt>

                    <dd class="mt-1 text-sm font-medium text-gray-900">
                        {{ $inventoryStock->created_at?->format('d M Y, H:i') ?? 'Not Available' }}
                    </dd>
                </div>

            </dl>

        @else

            <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-4">

                <p class="text-sm font-medium text-amber-800">
                    No inventory record found.
                </p>

                <p class="mt-1 text-sm text-amber-700">
                    This product has not yet been recorded in your store's inventory.
                    Its current quantity and inventory value are therefore displayed as zero.
                </p>

            </div>

        @endif

    </section>

    {{-- Read-only Notice --}}
    <div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3">

        <p class="text-sm leading-6 text-blue-800">
            This page is for viewing inventory information only.
            Stock quantities and average costs are updated through inventory transactions.
        </p>

    </div>

</div>
