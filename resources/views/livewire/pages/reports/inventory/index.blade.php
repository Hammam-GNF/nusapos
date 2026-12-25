<?php

use App\Models\Category;
use App\Services\Reports\InventoryReportService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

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
    public string $threshold = '5';

    public function mount(): void
    {
        Gate::authorize('view-reports');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedThreshold(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function categories()
    {
        Gate::authorize('view-reports');

        return Category::query()
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function filterErrors(): array
    {
        $validator = Validator::make(
            [
                'search' => $this->search,
                'category' => $this->category,
                'status' => $this->status,
                'threshold' => $this->threshold,
            ],
            [
                'search' => [
                    'nullable',
                    'string',
                    'max:100',
                ],
                'category' => [
                    'nullable',
                    'integer',
                    Rule::in($this->categories->pluck('id')->all()),
                ],
                'status' => [
                    'nullable',
                    Rule::in([
                        'healthy_stock',
                        'low_stock',
                        'out_of_stock',
                    ]),
                ],
                'threshold' => [
                    'required',
                    'numeric',
                    'min:0',
                    'max:99999999999.999',
                    'decimal:0,3',
                ],
            ]
        );

        return $validator->errors()->toArray();
    }

    #[Computed]
    public function reportSummary(): ?object
    {
        Gate::authorize('view-reports');

        if ($this->filterErrors !== []) {
            return null;
        }

        return app(InventoryReportService::class)->summary(
            storeId: (int) auth()->user()->store_id,
            threshold: (float) $this->threshold,
        );
    }

    #[Computed]
    public function products()
    {
        Gate::authorize('view-reports');

        if ($this->filterErrors !== []) {
            return null;
        }

        return app(InventoryReportService::class)->products(
            storeId: (int) auth()->user()->store_id,
            threshold: (float) $this->threshold,
            search: $this->search,
            categoryId: $this->category !== ''
                ? (int) $this->category
                : null,
            status: $this->status,
            perPage: 10,
        );
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->category = '';
        $this->status = '';
        $this->threshold = '5';

        $this->resetPage();
    }
};
?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    {{-- Page Header --}}
    <div>
        <h1 class="text-2xl font-semibold text-gray-900">
            Inventory Report
        </h1>

        <p class="mt-1 text-sm text-gray-600">
            Review current stock levels, low stock products, and inventory valuation.
        </p>
    </div>

    {{-- Filters --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
            <div>
                <label
                    for="inventorySearch"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    Search
                </label>

                <input
                    id="inventorySearch"
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Name, SKU, or barcode"
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                />

                @if (isset($this->filterErrors['search']))
                    <p class="mt-1 text-xs text-red-600">
                        {{ $this->filterErrors['search'][0] }}
                    </p>
                @endif
            </div>

            <div>
                <label
                    for="inventoryCategory"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    Category
                </label>

                <select
                    id="inventoryCategory"
                    wire:model.live="category"
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">All Categories</option>

                    @foreach ($this->categories as $item)
                        <option value="{{ $item->id }}">
                            {{ $item->name }}
                        </option>
                    @endforeach
                </select>

                @if (isset($this->filterErrors['category']))
                    <p class="mt-1 text-xs text-red-600">
                        {{ $this->filterErrors['category'][0] }}
                    </p>
                @endif
            </div>

            <div>
                <label
                    for="inventoryStatus"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    Stock Status
                </label>

                <select
                    id="inventoryStatus"
                    wire:model.live="status"
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">All Statuses</option>
                    <option value="healthy_stock">Healthy Stock</option>
                    <option value="low_stock">Low Stock</option>
                    <option value="out_of_stock">Out of Stock</option>
                </select>

                @if (isset($this->filterErrors['status']))
                    <p class="mt-1 text-xs text-red-600">
                        {{ $this->filterErrors['status'][0] }}
                    </p>
                @endif
            </div>

            <div>
                <label
                    for="inventoryThreshold"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    Low Stock Threshold
                </label>

                <input
                    id="inventoryThreshold"
                    type="number"
                    min="0"
                    step="0.001"
                    wire:model.live.debounce.500ms="threshold"
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                />

                @if (isset($this->filterErrors['threshold']))
                    <p class="mt-1 text-xs text-red-600">
                        {{ $this->filterErrors['threshold'][0] }}
                    </p>
                @endif
            </div>

            <div class="flex items-end">
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="w-full rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
                >
                    Reset Filters
                </button>
            </div>
        </div>

        <p class="mt-3 text-xs text-gray-500">
            The threshold applies to each product's own unit of measurement.
            It does not change permanent inventory settings.
        </p>
    </div>

    @if ($this->reportSummary !== null)
        {{-- Inventory Summary --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Total Products
                </p>

                <p class="mt-2 text-2xl font-semibold text-gray-900">
                    {{ number_format($this->reportSummary->total_products, 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Active products
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Healthy Stock
                </p>

                <p class="mt-2 text-2xl font-semibold text-green-700">
                    {{ number_format($this->reportSummary->healthy_stock_products, 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Above threshold
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Low Stock
                </p>

                <p class="mt-2 text-2xl font-semibold text-amber-700">
                    {{ number_format($this->reportSummary->low_stock_products, 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Requires attention
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Out of Stock
                </p>

                <p class="mt-2 text-2xl font-semibold text-red-700">
                    {{ number_format($this->reportSummary->out_of_stock_products, 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Zero or negative stock
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Inventory Value
                </p>

                <p class="mt-2 break-words text-2xl font-semibold text-indigo-700">
                    Rp{{ number_format((float) $this->reportSummary->total_inventory_value, 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Based on average cost
                </p>
            </div>
        </div>

        {{-- Inventory Breakdown --}}
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-5 py-4">
                <h2 class="text-base font-semibold text-gray-900">
                    Inventory Breakdown
                </h2>

                <p class="mt-1 text-sm text-gray-600">
                    Current stock and valuation, prioritized by stock status.
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="whitespace-nowrap px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Product
                            </th>

                            <th class="whitespace-nowrap px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                SKU
                            </th>

                            <th class="whitespace-nowrap px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Category
                            </th>

                            <th class="whitespace-nowrap px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Quantity
                            </th>

                            <th class="whitespace-nowrap px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Average Cost
                            </th>

                            <th class="whitespace-nowrap px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Inventory Value
                            </th>

                            <th class="whitespace-nowrap px-5 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Status
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-200 bg-white">
                        @forelse ($this->products as $product)
                            <tr
                                wire:key="inventory-report-{{ $product->id }}"
                                class="hover:bg-gray-50"
                            >
                                <td class="whitespace-nowrap px-5 py-4 text-sm font-medium text-gray-900">
                                    {{ $product->name }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-700">
                                    {{ $product->sku }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-700">
                                    {{ $product->category?->name ?? 'Uncategorized' }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-gray-700">
                                    {{ \App\Support\NumberFormatter::quantity($product->stock_quantity) }}
                                    {{ $product->unit?->abbreviation ?? '' }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-gray-700">
                                    Rp{{ number_format((float) $product->stock_average_cost, 0, ',', '.') }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                    Rp{{ number_format((float) $product->inventory_value, 0, ',', '.') }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-center">
                                    @if ($product->stock_status === 'out_of_stock')
                                        <span class="inline-flex rounded-full bg-red-100 px-2.5 py-1 text-xs font-medium text-red-700">
                                            Out of Stock
                                        </span>
                                    @elseif ($product->stock_status === 'low_stock')
                                        <span class="inline-flex rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-700">
                                            Low Stock
                                        </span>
                                    @else
                                        <span class="inline-flex rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-700">
                                            Healthy Stock
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-12 text-center">
                                    <p class="text-sm font-medium text-gray-900">
                                        No inventory report data found.
                                    </p>

                                    <p class="mt-1 text-sm text-gray-500">
                                        Try changing the search or filter criteria.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($this->products->hasPages())
                <div class="border-t border-gray-200 px-5 py-4">
                    {{ $this->products->links() }}
                </div>
            @endif
        </div>
    @else
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm text-gray-600">
                Select valid filters to view the inventory report.
            </p>
        </div>
    @endif
</div>
