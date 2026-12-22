<?php

use App\Models\StockMovement;
use App\Support\NumberFormatter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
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
    public string $movementType = '';

    #[Url]
    public string $dateFrom = '';

    #[Url]
    public string $dateTo = '';

    /**
     * Available movement types and their display labels.
     */
    private function movementTypes(): array
    {
        return [
            'purchase_in' => 'Purchase In',
            'adjustment_in' => 'Adjustment In',
            'adjustment_out' => 'Adjustment Out',
            'sale_out' => 'Sales Out',
            'sales_return_in' => 'Sales Return In',
        ];
    }

    /**
     * Validate a date using the expected Y-m-d format.
     */
    private function validDate(string $date): bool
    {
        if ($date === '') {
            return false;
        }

        try {
            $parsedDate = Carbon::createFromFormat('!Y-m-d', $date);

            return $parsedDate !== false
                && $parsedDate->format('Y-m-d') === $date;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Reset pagination when search changes.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Reset pagination when movement type changes.
     */
    public function updatedMovementType(): void
    {
        $this->resetPage();
    }

    /**
     * Reset pagination when the start date changes.
     */
    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    /**
     * Reset pagination when the end date changes.
     */
    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    /**
     * Reset all filters.
     */
    public function resetFilters(): void
    {
        $this->reset([
            'search',
            'movementType',
            'dateFrom',
            'dateTo',
        ]);

        $this->resetPage();
    }

    /**
     * Build the stock movement query for the authenticated user's store.
     */
    private function movementQuery(): Builder
    {
        $storeId = auth()->user()->store_id;
        $allowedMovementTypes = array_keys($this->movementTypes());

        $movementType = in_array(
            $this->movementType,
            $allowedMovementTypes,
            true
        ) ? $this->movementType : '';

        return StockMovement::query()
            ->with([
                'product:id,name,sku',
                'user:id,name',
            ])
            ->where('store_id', $storeId)
            ->when(
                trim($this->search) !== '',
                function ($query) {
                    $search = trim($this->search);

                    $query->whereHas('product', function ($productQuery) use ($search) {
                        $productQuery
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('sku', 'like', '%'.$search.'%');
                    });
                }
            )
            ->when(
                $movementType !== '',
                fn ($query) => $query->where(
                    'movement_type',
                    $movementType
                )
            )
            ->when(
                $this->validDate($this->dateFrom),
                fn ($query) => $query->whereDate(
                    'created_at',
                    '>=',
                    $this->dateFrom
                )
            )
            ->when(
                $this->validDate($this->dateTo),
                fn ($query) => $query->whereDate(
                    'created_at',
                    '<=',
                    $this->dateTo
                )
            );
    }

    /**
     * Render stock movement history.
     */
    public function with(): array
    {
        return [
            'movements' => $this->movementQuery()
                ->latest('created_at')
                ->latest('id')
                ->paginate(10),

            'movementTypes' => $this->movementTypes(),
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Stock Movement History
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Review inventory movements recorded in your store.
        </p>
    </div>

    {{-- Movement History Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        {{-- Table Header and Filters --}}
        <div class="space-y-4 border-b border-gray-200 p-5">

            <div>
                <h3 class="text-lg font-semibold text-gray-900">
                    Movement Records
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    Historical records of stock increases and decreases.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">

                {{-- Search --}}
                <div>
                    <label for="movement-search" class="sr-only">
                        Search products
                    </label>

                    <input
                        wire:model.live.debounce.300ms="search"
                        id="movement-search"
                        type="search"
                        placeholder="Search product or SKU..."
                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                </div>

                {{-- Movement Type Filter --}}
                <div>
                    <label for="movement-type" class="sr-only">
                        Filter by movement type
                    </label>

                    <select
                        wire:model.live="movementType"
                        id="movement-type"
                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">
                            All Movement Types
                        </option>

                        @foreach ($movementTypes as $value => $label)
                            <option value="{{ $value }}">
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Date From --}}
                <div>
                    <label for="movement-date-from" class="sr-only">
                        Start date
                    </label>

                    <input
                        wire:model.live="dateFrom"
                        id="movement-date-from"
                        type="date"
                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                </div>

                {{-- Date To --}}
                <div>
                    <label for="movement-date-to" class="sr-only">
                        End date
                    </label>

                    <input
                        wire:model.live="dateTo"
                        id="movement-date-to"
                        type="date"
                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                </div>

                {{-- Reset Filters --}}
                <div>
                    <button
                        type="button"
                        wire:click="resetFilters"
                        class="w-full rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
                    >
                        Reset Filters
                    </button>
                </div>

            </div>

            @if (
                $this->validDate($dateFrom)
                && $this->validDate($dateTo)
                && $dateFrom > $dateTo
            )
                <p class="text-sm text-amber-600">
                    The end date must not be earlier than the start date.
                </p>
            @endif

        </div>

        {{-- Responsive Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>

                        {{-- Date and Time --}}
                        <th class="whitespace-nowrap px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Date &amp; Time
                        </th>

                        {{-- Product --}}
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Product
                        </th>

                        {{-- Movement Type --}}
                        <th class="whitespace-nowrap px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Movement Type
                        </th>

                        {{-- Quantity --}}
                        <th class="whitespace-nowrap px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Quantity
                        </th>

                        {{-- Stock Before --}}
                        <th class="whitespace-nowrap px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Stock Before
                        </th>

                        {{-- Stock After --}}
                        <th class="whitespace-nowrap px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Stock After
                        </th>

                        {{-- User --}}
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Recorded By
                        </th>

                        {{-- Notes --}}
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Notes
                        </th>

                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">

                    @forelse ($movements as $movement)
                        <tr wire:key="stock-movement-{{ $movement->id }}">

                            {{-- Date and Time --}}
                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $movement->created_at?->format('d/m/Y H:i') ?? '-' }}
                            </td>

                            {{-- Product --}}
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $movement->product?->name ?? 'Deleted Product' }}
                                </div>

                                <div class="mt-1 text-xs text-gray-500">
                                    {{ $movement->product?->sku ?? '-' }}
                                </div>
                            </td>

                            {{-- Movement Type --}}
                            <td class="whitespace-nowrap px-6 py-4">
                                @php
                                    $movementLabel = $movementTypes[$movement->movement_type]
                                        ?? str($movement->movement_type)->replace('_', ' ')->title()->toString();

                                    $movementStyle = match ($movement->movement_type) {
                                        'purchase_in', 'adjustment_in', 'sales_return_in'
                                            => 'bg-green-100 text-green-700',

                                        'adjustment_out', 'sale_out'
                                            => 'bg-red-100 text-red-700',

                                        default => 'bg-gray-100 text-gray-700',
                                    };
                                @endphp

                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium {{ $movementStyle }}">
                                    {{ $movementLabel }}
                                </span>
                            </td>

                            {{-- Quantity --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium text-gray-900">
                                {{ NumberFormatter::quantity($movement->quantity) }}
                            </td>

                            {{-- Stock Before --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right text-sm text-gray-600">
                                {{ NumberFormatter::quantity($movement->stock_before) }}
                            </td>

                            {{-- Stock After --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium text-gray-900">
                                {{ NumberFormatter::quantity($movement->stock_after) }}
                            </td>

                            {{-- User --}}
                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $movement->user?->name ?? 'Deleted User' }}
                            </td>

                            {{-- Notes --}}
                            <td class="max-w-xs px-6 py-4 text-sm text-gray-600">
                                <span class="block truncate" title="{{ $movement->notes }}">
                                    {{ $movement->notes ?: '-' }}
                                </span>
                            </td>

                        </tr>

                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No stock movements found.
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
        @if ($movements->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $movements->links() }}
            </div>
        @endif

    </div>
</div>
