<?php

use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'search')]
    public string $search = '';

    #[Url(as: 'status')]
    public string $status = '';

    #[Url(as: 'date_from')]
    public ?string $dateFrom = null;

    #[Url(as: 'date_to')]
    public ?string $dateTo = null;

    #[Url(as: 'cashier')]
    public string $cashierId = '';

    public function updated(string $property): void
    {
        $this->resetPage();

        if ($property === 'dateFrom' || $property === 'dateTo') {
            $this->validateOnly($property);
        }
    }

    protected function rules(): array
    {
        return [
            'dateFrom' => ['nullable', 'date_format:Y-m-d'],
            'dateTo' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:dateFrom',
            ],
        ];
    }

    private function isManager(): bool
    {
        $user = auth()->user();

        return $user->hasRole('owner') || $user->hasRole('admin');
    }

    #[Computed]
    public function cashiers()
    {
        if (! $this->isManager()) {
            return collect();
        }

        return User::query()
            ->where('store_id', auth()->user()->store_id)
            ->whereHas('role', function (Builder $query) {
                $query->where('slug', 'cashier');
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function sales()
    {
        $user = auth()->user();

        $query = Sale::query()
            ->with(['user', 'customer'])
            ->where('store_id', $user->store_id);

        if (! $this->isManager()) {
            $query->where('user_id', $user->id);
        } elseif ($this->cashierId !== '') {
            $query->where('user_id', $this->cashierId);
        }

        if ($this->search !== '') {
            $query->where('invoice_number', 'like', '%'.$this->search.'%');
        }

        if (in_array($this->status, [
            Sale::STATUS_DRAFT,
            Sale::STATUS_COMPLETED,
            Sale::STATUS_PARTIALLY_RETURNED,
            Sale::STATUS_RETURNED,
        ], true)) {
            $query->where('status', $this->status);
        }

        if ($this->dateFrom !== null && $this->dateFrom !== '') {
            try {
                $dateFrom = Carbon::createFromFormat(
                    '!Y-m-d',
                    $this->dateFrom
                );

                $query->whereDate('transaction_date', '>=', $dateFrom);
            } catch (\Throwable) {
                // Invalid date input is ignored.
            }
        }

        if ($this->dateTo !== null && $this->dateTo !== '') {
            try {
                $dateTo = Carbon::createFromFormat(
                    '!Y-m-d',
                    $this->dateTo
                );

                $query->whereDate('transaction_date', '<=', $dateTo);
            } catch (\Throwable) {
                // Invalid date input is ignored.
            }
        }

        return $query
            ->latest('transaction_date')
            ->latest('id')
            ->paginate(10);
    }

    public function resetFilters(): void
    {
        $this->reset([
            'search',
            'status',
            'dateFrom',
            'dateTo',
            'cashierId',
        ]);

        $this->resetPage();
        $this->resetValidation();
    }
};
?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-gray-900">
                Sales History
            </h1>

            <p class="mt-1 text-sm text-gray-600">
                View and track sales transactions.
            </p>
        </div>

        <a
            href="{{ route('pos.index') }}"
            wire:navigate
            class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-indigo-700"
        >
            Open Point of Sale
        </a>
    </div>

    {{-- Filters --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label for="search" class="mb-1.5 block text-sm font-medium text-gray-700">
                    Invoice Number
                </label>

                <input
                    id="search"
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search invoice..."
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                />
            </div>

            <div>
                <label for="status" class="mb-1.5 block text-sm font-medium text-gray-700">
                    Status
                </label>

                <select
                    id="status"
                    wire:model.live="status"
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">All Statuses</option>
                    <option value="{{ Sale::STATUS_DRAFT }}">Draft</option>
                    <option value="{{ Sale::STATUS_COMPLETED }}">Completed</option>
                    <option value="{{ Sale::STATUS_PARTIALLY_RETURNED }}">Partially Returned</option>
                    <option value="{{ Sale::STATUS_RETURNED }}">Returned</option>
                </select>
            </div>

            @if ($this->isManager())
                <div>
                    <label for="cashierId" class="mb-1.5 block text-sm font-medium text-gray-700">
                        Cashier
                    </label>

                    <select
                        id="cashierId"
                        wire:model.live="cashierId"
                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">All Cashiers</option>

                        @foreach ($this->cashiers as $cashier)
                            <option value="{{ $cashier->id }}">
                                {{ $cashier->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label for="dateFrom" class="mb-1.5 block text-sm font-medium text-gray-700">
                    Date From
                </label>

                <input
                    id="dateFrom"
                    type="date"
                    wire:model.live="dateFrom"
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                />

                @error('dateFrom')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="dateTo" class="mb-1.5 block text-sm font-medium text-gray-700">
                    Date To
                </label>

                <input
                    id="dateTo"
                    type="date"
                    wire:model.live="dateTo"
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                />

                @error('dateTo')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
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
    </div>

    {{-- Sales Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-200 px-5 py-4">
            <h2 class="text-base font-semibold text-gray-900">
                Transactions
            </h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Invoice
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Customer
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Date
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Cashier
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Total
                        </th>

                        <th class="px-5 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Status
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Action
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">
                    @forelse ($this->sales as $sale)
                        <tr wire:key="sale-{{ $sale->id }}" class="hover:bg-gray-50">
                            <td class="whitespace-nowrap px-5 py-4">
                                <span class="text-sm font-medium text-gray-900">
                                    {{ $sale->invoice_number }}
                                </span>
                            </td>

                            <td class="px-5 py-4">
                                @if ($sale->customer)
                                    <span class="text-sm font-medium text-gray-900">
                                        {{ $sale->customer->name }}
                                    </span>
                                @else
                                    <span class="text-sm text-gray-500">
                                        Walk-in Customer
                                    </span>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-600">
                                {{ $sale->transaction_date->format('d M Y H:i') }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-600">
                                {{ $sale->user->name }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                Rp{{ number_format($sale->total_amount, 0, ',', '.') }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-center">
                                @switch($sale->status)
                                    @case(Sale::STATUS_COMPLETED)
                                        <span class="inline-flex rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-700">
                                            Completed
                                        </span>
                                        @break

                                    @case(Sale::STATUS_PARTIALLY_RETURNED)
                                        <span class="inline-flex rounded-full bg-orange-100 px-2.5 py-1 text-xs font-medium text-orange-700">
                                            Partially Returned
                                        </span>
                                        @break

                                    @case(Sale::STATUS_RETURNED)
                                        <span class="inline-flex rounded-full bg-red-100 px-2.5 py-1 text-xs font-medium text-red-700">
                                            Returned
                                        </span>
                                        @break

                                    @case(Sale::STATUS_DRAFT)
                                        <span class="inline-flex rounded-full bg-yellow-100 px-2.5 py-1 text-xs font-medium text-yellow-700">
                                            Draft
                                        </span>
                                        @break

                                    @default
                                        <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700">
                                            Unknown
                                        </span>
                                @endswitch
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right">
                                <a
                                    href="{{ route('pos.sales.show', $sale) }}"
                                    wire:navigate
                                    class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                >
                                    View Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No transactions found.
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

        <div class="border-t border-gray-200 px-5 py-4">
            {{ $this->sales->links() }}
        </div>
    </div>
</div>
