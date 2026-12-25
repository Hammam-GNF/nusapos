<?php

use App\Models\Category;
use App\Models\Product;
use App\Support\NumberFormatter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $sortBy = 'name';

    #[Url]
    public string $sortDirection = 'asc';

    /**
     * Reset pagination when search changes.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Reset pagination when category changes.
     */
    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    /**
     * Reset pagination when stock status changes.
     */
    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * Toggle sorting for an allowed column.
     */
    public function sort(string $column): void
    {
        $allowedColumns = [
            'name',
            'quantity',
            'average_cost',
        ];

        if (! in_array($column, $allowedColumns, true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc'
                ? 'desc'
                : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }

        $this->resetPage();
    }

    /**
     * Build the inventory product query for the authenticated user's store.
     *
     * Products without an inventory stock record are included with
     * zero quantity and zero average cost.
     */
    private function inventoryQuery(): Builder
    {
        $storeId = auth()->user()->store_id;

        return Product::query()
            ->leftJoin('inventory_stocks', function ($join) use ($storeId) {
                $join->on('inventory_stocks.product_id', '=', 'products.id')
                    ->where('inventory_stocks.store_id', '=', $storeId);
            })
            ->select('products.*')
            ->selectRaw('COALESCE(inventory_stocks.quantity, 0) AS stock_quantity')
            ->selectRaw('COALESCE(inventory_stocks.average_cost, 0) AS stock_average_cost')
            ->selectRaw(
                'COALESCE(inventory_stocks.quantity, 0) * COALESCE(inventory_stocks.average_cost, 0) AS inventory_value'
            )
            ->with(['category', 'brand', 'unit'])
            ->where('products.is_active', true)
            ->when(
                trim($this->search) !== '',
                function ($query) {
                    $search = trim($this->search);

                    $query->where(function ($query) use ($search) {
                        $query->where('products.name', 'like', '%'.$search.'%')
                            ->orWhere('products.sku', 'like', '%'.$search.'%')
                            ->orWhere('products.barcode', 'like', '%'.$search.'%');
                    });
                }
            )
            ->when(
                $this->category !== '',
                fn ($query) => $query->where(
                    'products.category_id',
                    (int) $this->category
                )
            )
            ->when(
                $this->status === 'in_stock',
                fn ($query) => $query->whereRaw(
                    'COALESCE(inventory_stocks.quantity, 0) > 0'
                )
            )
            ->when(
                $this->status === 'out_of_stock',
                fn ($query) => $query->whereRaw(
                    'COALESCE(inventory_stocks.quantity, 0) = 0'
                )
            );
    }

    /**
     * Get inventory summary for all active products in the current store.
     *
     * Summary values are independent of the table filters.
     */
    private function inventorySummary(): object
    {
        $storeId = auth()->user()->store_id;

        return DB::table('products')
            ->leftJoin('inventory_stocks', function ($join) use ($storeId) {
                $join->on('inventory_stocks.product_id', '=', 'products.id')
                    ->where('inventory_stocks.store_id', '=', $storeId);
            })
            ->where('products.is_active', true)
            ->selectRaw('COUNT(products.id) AS total_products')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN COALESCE(inventory_stocks.quantity, 0) > 0 THEN 1 ELSE 0 END), 0) AS in_stock_products'
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN COALESCE(inventory_stocks.quantity, 0) = 0 THEN 1 ELSE 0 END), 0) AS out_of_stock_products'
            )
            ->selectRaw(
                'COALESCE(SUM(COALESCE(inventory_stocks.quantity, 0) * COALESCE(inventory_stocks.average_cost, 0)), 0) AS total_inventory_value'
            )
            ->first();
    }

    /**
     * Render inventory overview.
     */
    public function with(): array
    {
        $allowedSortColumns = [
            'name',
            'quantity',
            'average_cost',
        ];

        $sortColumn = in_array($this->sortBy, $allowedSortColumns, true)
            ? $this->sortBy
            : 'name';

        $sortDirection = $this->sortDirection === 'desc'
            ? 'desc'
            : 'asc';

        $products = $this->inventoryQuery()
            ->orderBy(
                match ($sortColumn) {
                    'name' => 'products.name',
                    'quantity' => 'stock_quantity',
                    default => 'stock_average_cost',
                },
                $sortDirection
            )
            ->orderBy('products.id')
            ->paginate(10);

        return [
            'products' => $products,
            'categories' => Category::query()
                ->orderBy('name')
                ->get(['id', 'name']),
            'summary' => $this->inventorySummary(),
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Inventory Overview
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Monitor product stock levels and inventory value in your store.
        </p>
    </div>

    {{-- Inventory Summary --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">

        {{-- Total Products --}}
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-gray-500">
                    Total Products
                </p>

                <div class="rounded-lg bg-indigo-50 p-2 text-indigo-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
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
                {{ number_format($summary->total_products) }}
            </p>

            <p class="mt-1 text-xs text-gray-500">
                Active products
            </p>
        </div>

        {{-- In Stock --}}
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-gray-500">
                    In Stock
                </p>

                <div class="rounded-lg bg-green-50 p-2 text-green-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="m5 12 4 4L19 6"
                        />
                    </svg>
                </div>
            </div>

            <p class="mt-3 text-2xl font-semibold text-gray-900">
                {{ number_format($summary->in_stock_products) }}
            </p>

            <p class="mt-1 text-xs text-gray-500">
                Products with available stock
            </p>
        </div>

        {{-- Out of Stock --}}
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-gray-500">
                    Out of Stock
                </p>

                <div class="rounded-lg bg-red-50 p-2 text-red-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M6 6l12 12M18 6 6 18"
                        />
                    </svg>
                </div>
            </div>

            <p class="mt-3 text-2xl font-semibold text-gray-900">
                {{ number_format($summary->out_of_stock_products) }}
            </p>

            <p class="mt-1 text-xs text-gray-500">
                Products with zero stock
            </p>
        </div>

        {{-- Inventory Value --}}
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-gray-500">
                    Inventory Value
                </p>

                <div class="rounded-lg bg-blue-50 p-2 text-blue-600">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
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
                Rp {{ number_format((float) $summary->total_inventory_value, 0, ',', '.') }}
            </p>

            <p class="mt-1 text-xs text-gray-500">
                Based on current average cost
            </p>
        </div>

    </div>

    {{-- Inventory Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        {{-- Table Header and Filters --}}
        <div class="space-y-4 border-b border-gray-200 p-5">

            <div>
                <h3 class="text-lg font-semibold text-gray-900">
                    Stock List
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    Current inventory for active products in your store.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">

                {{-- Search --}}
                <div>
                    <label for="inventory-search" class="sr-only">
                        Search products
                    </label>

                    <input
                        wire:model.live.debounce.300ms="search"
                        id="inventory-search"
                        type="search"
                        placeholder="Search name, SKU, barcode..."
                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                </div>

                {{-- Category Filter --}}
                <div>
                    <label for="inventory-category" class="sr-only">
                        Filter by category
                    </label>

                    <select
                        wire:model.live="category"
                        id="inventory-category"
                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">
                            All Categories
                        </option>

                        @foreach ($categories as $item)
                            <option value="{{ $item->id }}">
                                {{ $item->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Stock Status Filter --}}
                <div>
                    <label for="inventory-status" class="sr-only">
                        Filter by stock status
                    </label>

                    <select
                        wire:model.live="status"
                        id="inventory-status"
                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">
                            All Stock Status
                        </option>

                        <option value="in_stock">
                            In Stock
                        </option>

                        <option value="out_of_stock">
                            Out of Stock
                        </option>
                    </select>
                </div>

                {{-- Reset Filters --}}
                <div>
                    <button
                        type="button"
                        wire:click="$set('search', ''); $set('category', ''); $set('status', ''); $set('sortBy', 'name'); $set('sortDirection', 'asc'); $set('page', 1)"
                        class="w-full rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
                    >
                        Reset Filters
                    </button>
                </div>

            </div>
        </div>

        {{-- Responsive Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>

                        {{-- Product --}}
                        <th class="px-6 py-3 text-left">
                            <button
                                type="button"
                                wire:click="sort('name')"
                                class="inline-flex items-center gap-1 text-xs font-semibold uppercase tracking-wider text-gray-500 hover:text-gray-900"
                            >
                                Product

                                @if ($sortBy === 'name')
                                    <span>{!! $sortDirection === 'asc' ? '&uarr;' : '&darr;' !!}</span>
                                @endif
                            </button>
                        </th>

                        {{-- SKU --}}
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            SKU
                        </th>

                        {{-- Category --}}
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Category
                        </th>

                        {{-- Quantity --}}
                        <th class="px-6 py-3 text-right">
                            <button
                                type="button"
                                wire:click="sort('quantity')"
                                class="inline-flex items-center gap-1 text-xs font-semibold uppercase tracking-wider text-gray-500 hover:text-gray-900"
                            >
                                Quantity

                                @if ($sortBy === 'quantity')
                                    <span>{!! $sortDirection === 'asc' ? '&uarr;' : '&darr;' !!}</span>
                                @endif
                            </button>
                        </th>

                        {{-- Average Cost --}}
                        <th class="px-6 py-3 text-right">
                            <button
                                type="button"
                                wire:click="sort('average_cost')"
                                class="inline-flex items-center gap-1 text-xs font-semibold uppercase tracking-wider text-gray-500 hover:text-gray-900"
                            >
                                Average Cost

                                @if ($sortBy === 'average_cost')
                                    <span>{!! $sortDirection === 'asc' ? '&uarr;' : '&darr;' !!}</span>
                                @endif
                            </button>
                        </th>

                        {{-- Inventory Value --}}
                        <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Inventory Value
                        </th>

                        {{-- Status --}}
                        <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Status
                        </th>

                        {{-- Actions --}}
                        <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Actions
                        </th>

                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">

                    @forelse ($products as $product)
                        <tr wire:key="inventory-product-{{ $product->id }}">

                            {{-- Product --}}
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $product->name }}
                                </div>

                                <div class="mt-1 text-xs text-gray-500">
                                    {{ $product->brand?->name ?? 'No brand' }}
                                </div>
                            </td>

                            {{-- SKU --}}
                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $product->sku }}
                            </td>

                            {{-- Category --}}
                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $product->category?->name ?? 'Uncategorized' }}
                            </td>

                            {{-- Quantity --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium text-gray-900">
                                {{ NumberFormatter::quantity($product->stock_quantity) }}
                                {{ $product->unit?->name ?? '' }}
                            </td>

                            {{-- Average Cost --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right text-sm text-gray-600">
                                Rp {{ number_format((float) $product->stock_average_cost, 0, ',', '.') }}
                            </td>

                            {{-- Inventory Value --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium text-gray-900">
                                Rp {{ number_format((float) $product->inventory_value, 0, ',', '.') }}
                            </td>

                            {{-- Status --}}
                            <td class="whitespace-nowrap px-6 py-4 text-center">
                                @if ((float) $product->stock_quantity > 0)
                                    <span class="inline-flex rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-700">
                                        In Stock
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-red-100 px-2.5 py-1 text-xs font-medium text-red-700">
                                        Out of Stock
                                    </span>
                                @endif
                            </td>

                            {{-- Actions --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right">
                                <a
                                    href="{{ route('inventory.show', $product->id) }}"
                                    wire:navigate
                                    class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                >
                                    View Details
                                </a>
                            </td>

                        </tr>

                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No products found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    Try changing your search or filter criteria.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($products->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $products->links() }}
            </div>
        @endif

    </div>
</div>
