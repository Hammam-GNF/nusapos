<?php

use App\Services\Reports\ProfitReportService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Url]
    public string $dateFrom = '';

    #[Url]
    public string $dateTo = '';

    public function mount(): void
    {
        Gate::authorize('view-reports');

        if ($this->dateFrom === '') {
            $this->dateFrom = now()->startOfMonth()->toDateString();
        }

        if ($this->dateTo === '') {
            $this->dateTo = now()->toDateString();
        }
    }

    #[Computed]
    public function filterErrors(): array
    {
        $validator = Validator::make(
            [
                'dateFrom' => $this->dateFrom,
                'dateTo' => $this->dateTo,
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
            ],
            [
                'dateFrom.required' => 'The start date is required.',
                'dateFrom.date_format' => 'The start date must be a valid date.',
                'dateTo.required' => 'The end date is required.',
                'dateTo.date_format' => 'The end date must be a valid date.',
                'dateTo.after_or_equal' => 'The end date must be on or after the start date.',
            ]
        );

        return $validator->errors()->toArray();
    }

    #[Computed]
    public function reportSummary(): ?array
    {
        Gate::authorize('view-reports');

        if ($this->filterErrors !== []) {
            return null;
        }

        return app(ProfitReportService::class)->generate(
            storeId: (int) auth()->user()->store_id,
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
        );
    }

    public function resetFilters(): void
    {
        $this->dateFrom = now()->startOfMonth()->toDateString();
        $this->dateTo = now()->toDateString();
    }
};
?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    {{-- Page Header --}}
    <div>
        <h1 class="text-2xl font-semibold text-gray-900">
            Profit Report
        </h1>

        <p class="mt-1 text-sm text-gray-600">
            Review revenue, cost of goods sold, expenses, and estimated operating profit.
        </p>
    </div>

    {{-- Filters --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label
                    for="profitDateFrom"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    Start Date
                </label>

                <input
                    id="profitDateFrom"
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
                    for="profitDateTo"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    End Date
                </label>

                <input
                    id="profitDateTo"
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

    @if ($this->reportSummary !== null)
        @php
            $report = $this->reportSummary;
        @endphp

        {{-- Profit Summary --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Net Revenue
                </p>

                <p class="mt-2 break-words text-2xl font-semibold text-indigo-700">
                    Rp{{ number_format($report['net_revenue'], 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Revenue after returns, excluding tax
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Gross Profit
                </p>

                <p @class([
                    'mt-2 break-words text-2xl font-semibold',
                    'text-green-700' => $report['gross_profit'] >= 0,
                    'text-red-700' => $report['gross_profit'] < 0,
                ])>
                    Rp{{ number_format($report['gross_profit'], 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Net revenue minus net cost of goods sold
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Total Expenses
                </p>

                <p class="mt-2 break-words text-2xl font-semibold text-red-700">
                    Rp{{ number_format($report['total_expenses'], 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Recorded store expenses
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Estimated Operating Profit
                </p>

                <p @class([
                    'mt-2 break-words text-2xl font-semibold',
                    'text-green-700' => $report['operating_profit'] >= 0,
                    'text-red-700' => $report['operating_profit'] < 0,
                ])>
                    Rp{{ number_format($report['operating_profit'], 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Gross profit minus recorded expenses
                </p>
            </div>
        </div>

        {{-- Calculation Breakdown --}}
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-5 py-4">
                <h2 class="text-base font-semibold text-gray-900">
                    Profit Calculation Breakdown
                </h2>

                <p class="mt-1 text-sm text-gray-600">
                    Revenue, cost, returns, and expenses for the selected period.
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Description
                            </th>

                            <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Amount
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-200">
                        @foreach ([
                            'sales_revenue' => 'Sales Revenue (Excluding Tax)',
                            'return_revenue' => 'Return Revenue',
                            'net_revenue' => 'Net Revenue',
                            'sales_cost' => 'Sales Cost of Goods Sold',
                            'recovered_cost' => 'Recovered Cost from Restock',
                            'net_cost' => 'Net Cost of Goods Sold',
                            'gross_profit' => 'Gross Profit',
                            'total_expenses' => 'Total Expenses',
                            'operating_profit' => 'Estimated Operating Profit',
                        ] as $key => $label)
                            <tr
                                wire:key="profit-breakdown-{{ $key }}"
                                @class([
                                    'bg-gray-50' => in_array($key, [
                                        'net_revenue',
                                        'net_cost',
                                        'gross_profit',
                                        'operating_profit',
                                    ], true),
                                ])
                            >
                                <td @class([
                                    'px-5 py-4 text-sm text-gray-700',
                                    'font-semibold text-gray-900' => in_array($key, [
                                        'net_revenue',
                                        'net_cost',
                                        'gross_profit',
                                        'operating_profit',
                                    ], true),
                                ])>
                                    {{ $label }}
                                </td>

                                <td @class([
                                    'whitespace-nowrap px-5 py-4 text-right text-sm font-medium',
                                    'text-gray-900' => $report[$key] >= 0,
                                    'text-red-700' => $report[$key] < 0,
                                ])>
                                    Rp{{ number_format($report[$key], 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm text-gray-600">
                Select a valid date range to view the profit report.
            </p>
        </div>
    @endif
</div>
