<?php

use App\Models\CashierShift;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'date_from')]
    public ?string $dateFrom = null;

    #[Url(as: 'date_to')]
    public ?string $dateTo = null;

    #[Url(as: 'cashier')]
    public string $cashierId = '';

    #[Url(as: 'status')]
    public string $status = '';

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

    #[Computed]
    public function cashiers()
    {
        return User::query()
            ->whereHas('cashierShifts', function ($query) {
                $query->where('store_id', auth()->user()->store_id);
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function shifts()
    {
        $query = CashierShift::query()
            ->where('store_id', auth()->user()->store_id)
            ->with('user:id,name');

        if ($this->cashierId !== '') {
            $query->where('user_id', $this->cashierId);
        }

        if (in_array($this->status, [
            CashierShift::STATUS_OPEN,
            CashierShift::STATUS_CLOSED,
        ], true)) {
            $query->where('status', $this->status);
        }

        if (Validator::make(
            ['dateFrom' => $this->dateFrom],
            ['dateFrom' => ['nullable', 'date_format:Y-m-d']]
        )->passes() && $this->dateFrom) {
            $query->whereDate('opened_at', '>=', $this->dateFrom);
        }

        if (Validator::make(
            ['dateTo' => $this->dateTo],
            ['dateTo' => ['nullable', 'date_format:Y-m-d']]
        )->passes() && $this->dateTo) {
            $query->whereDate('opened_at', '<=', $this->dateTo);
        }

        return $query
            ->latest('opened_at')
            ->latest('id')
            ->paginate(10);
    }

    public function resetFilters(): void
    {
        $this->reset([
            'dateFrom',
            'dateTo',
            'cashierId',
            'status',
        ]);

        $this->resetPage();
        $this->resetValidation();
    }
};
?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    {{-- Page Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-gray-900">
                Cashier Shift History
            </h1>

            <p class="mt-1 text-sm text-gray-600">
                View and track cashier shifts and cash reconciliation.
            </p>
        </div>
    </div>

    {{-- Filters --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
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
                    <option value="{{ CashierShift::STATUS_OPEN }}">Open</option>
                    <option value="{{ CashierShift::STATUS_CLOSED }}">Closed</option>
                </select>
            </div>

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

    {{-- Shift History Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-200 px-5 py-4">
            <h2 class="text-base font-semibold text-gray-900">
                Shift History
            </h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Cashier
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Opened At
                        </th>

                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Closed At
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Opening
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Expected
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Actual
                        </th>

                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Difference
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
                    @forelse ($this->shifts as $shift)
                        <tr wire:key="shift-{{ $shift->id }}" class="hover:bg-gray-50">
                            <td class="whitespace-nowrap px-5 py-4">
                                <span class="text-sm font-medium text-gray-900">
                                    {{ $shift->user?->name ?? '-' }}
                                </span>
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-600">
                                {{ $shift->opened_at?->format('d M Y H:i') ?? '-' }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-600">
                                {{ $shift->closed_at?->format('d M Y H:i') ?? '-' }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                Rp{{ number_format($shift->opening_balance, 0, ',', '.') }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                {{ $shift->expected_balance !== null
                                    ? 'Rp'.number_format($shift->expected_balance, 0, ',', '.')
                                    : '-' }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                {{ $shift->actual_balance !== null
                                    ? 'Rp'.number_format($shift->actual_balance, 0, ',', '.')
                                    : '-' }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium {{ $shift->difference !== null && $shift->difference < 0 ? 'text-red-700' : 'text-gray-900' }}">
                                {{ $shift->difference !== null
                                    ? 'Rp'.number_format($shift->difference, 0, ',', '.')
                                    : '-' }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-center">
                                @switch($shift->status)
                                    @case(CashierShift::STATUS_OPEN)
                                        <span class="inline-flex rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-700">
                                            Open
                                        </span>
                                        @break

                                    @case(CashierShift::STATUS_CLOSED)
                                        <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700">
                                            Closed
                                        </span>
                                        @break

                                    @default
                                        <span class="inline-flex rounded-full bg-yellow-100 px-2.5 py-1 text-xs font-medium text-yellow-700">
                                            Unknown
                                        </span>
                                @endswitch
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right">
                                <a
                                    href="{{ route('pos.shifts.history.show', $shift) }}"
                                    wire:navigate
                                    class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                >
                                    View Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-5 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No cashier shifts found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    Try changing your filter criteria.
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-gray-200 px-5 py-4">
            {{ $this->shifts->links() }}
        </div>
    </div>
</div>
