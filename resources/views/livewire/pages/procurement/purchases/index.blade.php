<?php

use App\Models\Purchase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends \Livewire\Volt\Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $dateFrom = '';

    #[Url]
    public string $dateTo = '';

    private array $availableStatuses = [
        'draft',
        'ordered',
        'partially_received',
        'received',
        'cancelled',
    ];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        if (! in_array($this->status, $this->availableStatuses, true)) {
            $this->status = '';
        }

        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset([
            'search',
            'status',
            'dateFrom',
            'dateTo',
        ]);

        $this->resetPage();
    }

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

    public function with(): array
    {
        $storeId = auth()->user()->store_id;

        $purchases = Purchase::query()
            ->with([
                'supplier:id,name',
                'user:id,name',
            ])
            ->withCount('items')
            ->where('store_id', $storeId)
            ->when($this->search !== '', function (Builder $query) {
                $search = trim($this->search);

                $query->where(function (Builder $query) use ($search) {
                    $query->where('purchase_number', 'like', "%{$search}%")
                        ->orWhereHas('supplier', function (Builder $supplierQuery) use ($search) {
                            $supplierQuery->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when(
                in_array($this->status, $this->availableStatuses, true),
                fn (Builder $query) => $query->where('status', $this->status)
            )
            ->when(
                $this->validDate($this->dateFrom),
                fn (Builder $query) => $query->whereDate('purchase_date', '>=', $this->dateFrom)
            )
            ->when(
                $this->validDate($this->dateTo),
                fn (Builder $query) => $query->whereDate('purchase_date', '<=', $this->dateTo)
            )
            ->latest('purchase_date')
            ->latest('id')
            ->paginate(10);

        return [
            'purchases' => $purchases,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h2 class="text-2xl font-semibold text-gray-900">
                Purchase Order Management
            </h2>

            <p class="mt-1 text-sm text-gray-600">
                Manage and monitor purchase orders from suppliers.
            </p>
        </div>

        <a
            href="{{ route('procurement.purchases.create') }}"
            wire:navigate
            class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700"
        >
            + Create Purchase Order
        </a>

    </div>

    {{-- Filter Section --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Filter Purchase Orders
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Search and filter purchase orders by keyword, status, or date.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-4">

            {{-- Search --}}
            <div class="xl:col-span-2">
                <label for="search" class="block text-sm font-medium text-gray-700">
                    Search Purchase Orders
                </label>

                <input
                    wire:model.live.debounce.300ms="search"
                    id="search"
                    type="search"
                    placeholder="Search PO number or supplier name..."
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
            </div>

            {{-- Status --}}
            <div>
                <label for="status" class="block text-sm font-medium text-gray-700">
                    Status
                </label>

                <select
                    wire:model.live="status"
                    id="status"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">All Statuses</option>
                    <option value="draft">Draft</option>
                    <option value="ordered">Ordered</option>
                    <option value="partially_received">Partially Received</option>
                    <option value="received">Received</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>

            {{-- Reset --}}
            <div class="flex items-end">
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="w-full rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 shadow-sm transition hover:bg-gray-50"
                >
                    Reset Filters
                </button>
            </div>

            {{-- Date From --}}
            <div>
                <label for="dateFrom" class="block text-sm font-medium text-gray-700">
                    Date From
                </label>

                <input
                    wire:model.live="dateFrom"
                    id="dateFrom"
                    type="date"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
            </div>

            {{-- Date To --}}
            <div>
                <label for="dateTo" class="block text-sm font-medium text-gray-700">
                    Date To
                </label>

                <input
                    wire:model.live="dateTo"
                    id="dateTo"
                    type="date"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
            </div>

        </div>
    </div>

    {{-- Purchase Order Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        {{-- Table Header --}}
        <div class="flex flex-col gap-2 border-b border-gray-200 p-5">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">
                    Purchase Orders
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    List of purchase orders registered for your outlet.
                </p>
            </div>
        </div>

        {{-- Responsive Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="whitespace-nowrap px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            PO Number
                        </th>

                        <th class="whitespace-nowrap px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Date
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Supplier
                        </th>

                        <th class="whitespace-nowrap px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Created By
                        </th>

                        <th class="whitespace-nowrap px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Items
                        </th>

                        <th class="whitespace-nowrap px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Total
                        </th>

                        <th class="whitespace-nowrap px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Status
                        </th>

                        <th class="whitespace-nowrap px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Actions
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">

                    @forelse ($purchases as $purchase)
                        <tr wire:key="purchase-{{ $purchase->id }}" class="transition hover:bg-gray-50">

                            {{-- PO Number --}}
                            <td class="whitespace-nowrap px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $purchase->purchase_number }}
                                </div>
                            </td>

                            {{-- Date --}}
                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $purchase->purchase_date->format('d/m/Y') }}
                            </td>

                            {{-- Supplier --}}
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $purchase->supplier->name }}
                                </div>
                            </td>

                            {{-- Created By --}}
                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $purchase->user->name }}
                            </td>

                            {{-- Items --}}
                            <td class="whitespace-nowrap px-6 py-4 text-center text-sm text-gray-600">
                                {{ $purchase->items_count }}
                            </td>

                            {{-- Total --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium text-gray-900">
                                Rp {{ number_format($purchase->total_amount, 0, ',', '.') }}
                            </td>

                            {{-- Status --}}
                            <td class="whitespace-nowrap px-6 py-4 text-center">
                                @php
                                    $statusClasses = [
                                        'draft' => 'bg-gray-100 text-gray-700',
                                        'ordered' => 'bg-blue-100 text-blue-700',
                                        'partially_received' => 'bg-amber-100 text-amber-700',
                                        'received' => 'bg-green-100 text-green-700',
                                        'cancelled' => 'bg-red-100 text-red-700',
                                    ];

                                    $statusLabels = [
                                        'draft' => 'Draft',
                                        'ordered' => 'Ordered',
                                        'partially_received' => 'Partially Received',
                                        'received' => 'Received',
                                        'cancelled' => 'Cancelled',
                                    ];
                                @endphp

                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium {{ $statusClasses[$purchase->status] ?? 'bg-gray-100 text-gray-700' }}">
                                    {{ $statusLabels[$purchase->status] ?? ucfirst($purchase->status) }}
                                </span>
                            </td>

                            {{-- Actions --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right">
                                <a
                                    href="{{ route('procurement.purchases.show', $purchase->id) }}"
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
                                    No purchase orders found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    Try changing your search keywords or filters.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($purchases->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $purchases->links() }}
            </div>
        @endif

    </div>
</div>
