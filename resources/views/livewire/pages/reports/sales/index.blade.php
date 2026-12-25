<?php

use App\Services\Reports\SalesReportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Url(as: 'date_from')]
    public ?string $dateFrom = null;

    #[Url(as: 'date_to')]
    public ?string $dateTo = null;

    #[Url(as: 'cashier')]
    public string $cashierId = '';

    public function mount(): void
    {
        Gate::authorize('view-reports');

        $this->dateFrom ??= now()->startOfMonth()->toDateString();
        $this->dateTo ??= now()->toDateString();
    }

    #[Computed]
    public function cashiers()
    {
        Gate::authorize('view-reports');

        $storeId = auth()->user()->store_id;

        return DB::table('users')
            ->whereIn('id', function ($query) use ($storeId) {
                $query->select('user_id')
                    ->from('sales')
                    ->where('store_id', $storeId)
                    ->whereNotNull('user_id');
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function filterErrors(): array
    {
        $validator = Validator::make(
            [
                'dateFrom' => $this->dateFrom,
                'dateTo' => $this->dateTo,
                'cashierId' => $this->cashierId,
            ],
            [
                'dateFrom' => [
                    'required',
                    'date_format:Y-m-d',
                ],
                'dateTo' => [
                    'required',
                    'date_format:Y-m-d',
                    'after_or_equal:dateFrom',
                ],
                'cashierId' => [
                    'nullable',
                    'integer',
                    Rule::in($this->cashiers->pluck('id')->all()),
                ],
            ]
        );

        return $validator->errors()->toArray();
    }

    #[Computed]
    public function report(): ?array
    {
        Gate::authorize('view-reports');

        if ($this->filterErrors !== []) {
            return null;
        }

        return app(SalesReportService::class)->generate(
            storeId: (int) auth()->user()->store_id,
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            cashierId: $this->cashierId !== ''
                ? (int) $this->cashierId
                : null,
        );
    }

    public function resetFilters(): void
    {
        $this->dateFrom = now()->startOfMonth()->toDateString();
        $this->dateTo = now()->toDateString();
        $this->cashierId = '';
    }
};
?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    {{-- Page Header --}}
    <div>
        <h1 class="text-2xl font-semibold text-gray-900">
            Sales Report
        </h1>

        <p class="mt-1 text-sm text-gray-600">
            Review sales performance, returns, and daily revenue.
        </p>
    </div>

    {{-- Filters --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label
                    for="dateFrom"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    Start Date
                </label>

                <input
                    id="dateFrom"
                    type="date"
                    wire:model.live="dateFrom"
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                />

                @if (isset($this->filterErrors['dateFrom']))
                    <p class="mt-1 text-xs text-red-600">
                        {{ $this->filterErrors['dateFrom'][0] }}
                    </p>
                @endif
            </div>

            <div>
                <label
                    for="dateTo"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    End Date
                </label>

                <input
                    id="dateTo"
                    type="date"
                    wire:model.live="dateTo"
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                />

                @if (isset($this->filterErrors['dateTo']))
                    <p class="mt-1 text-xs text-red-600">
                        {{ $this->filterErrors['dateTo'][0] }}
                    </p>
                @endif
            </div>

            <div>
                <label
                    for="cashierId"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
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

                @if (isset($this->filterErrors['cashierId']))
                    <p class="mt-1 text-xs text-red-600">
                        {{ $this->filterErrors['cashierId'][0] }}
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
    </div>

    @if ($this->report !== null)
        {{-- Report Summary --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Total Transactions
                </p>

                <p class="mt-2 text-2xl font-semibold text-gray-900">
                    {{ number_format($this->report['total_transactions'], 0, ',', '.') }}
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Gross Sales
                </p>

                <p class="mt-2 text-2xl font-semibold text-gray-900">
                    Rp{{ number_format($this->report['gross_sales'], 0, ',', '.') }}
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Total Returns
                </p>

                <p class="mt-2 text-2xl font-semibold text-red-700">
                    Rp{{ number_format($this->report['total_returns'], 0, ',', '.') }}
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Net Sales
                </p>

                <p class="mt-2 text-2xl font-semibold text-indigo-700">
                    Rp{{ number_format($this->report['net_sales'], 0, ',', '.') }}
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Average Transaction Value
                </p>

                <p class="mt-2 text-2xl font-semibold text-gray-900">
                    Rp{{ number_format($this->report['average_transaction'], 0, ',', '.') }}
                </p>
            </div>
        </div>

        {{-- Daily Sales Breakdown --}}
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-5 py-4">
                <h2 class="text-base font-semibold text-gray-900">
                    Daily Sales Breakdown
                </h2>

                <p class="mt-1 text-sm text-gray-600">
                    Daily transactions, sales, and returns for the selected period.
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="whitespace-nowrap px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Date
                            </th>

                            <th class="whitespace-nowrap px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Transactions
                            </th>

                            <th class="whitespace-nowrap px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Gross Sales
                            </th>

                            <th class="whitespace-nowrap px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Returns
                            </th>

                            <th class="whitespace-nowrap px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Net Sales
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-200 bg-white">
                        @forelse ($this->report['daily'] as $day)
                            <tr
                                wire:key="sales-report-{{ $day['date'] }}"
                                class="hover:bg-gray-50"
                            >
                                <td class="whitespace-nowrap px-5 py-4 text-sm font-medium text-gray-900">
                                    {{ \Illuminate\Support\Carbon::parse($day['date'])->format('d M Y') }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-gray-700">
                                    {{ number_format($day['total_transactions'], 0, ',', '.') }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-gray-700">
                                    Rp{{ number_format($day['gross_sales'], 0, ',', '.') }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm text-red-700">
                                    Rp{{ number_format($day['total_returns'], 0, ',', '.') }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                    Rp{{ number_format($day['net_sales'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-12 text-center">
                                    <p class="text-sm font-medium text-gray-900">
                                        No sales report data found.
                                    </p>

                                    <p class="mt-1 text-sm text-gray-500">
                                        Try changing the date range or cashier filter.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm text-gray-600">
                Select a valid date range and cashier to view the report.
            </p>
        </div>
    @endif
</div>
