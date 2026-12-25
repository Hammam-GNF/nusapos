<?php

use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Services\Reports\ExpenseReportService;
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
    public string $dateFrom = '';

    #[Url]
    public string $dateTo = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $paymentMethod = '';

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

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    public function updatedPaymentMethod(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function categories()
    {
        Gate::authorize('view-reports');

        return ExpenseCategory::query()
            ->where('store_id', auth()->user()->store_id)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function paymentMethods()
    {
        Gate::authorize('view-reports');

        return PaymentMethod::query()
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
                'category' => $this->category,
                'paymentMethod' => $this->paymentMethod,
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
                'category' => [
                    'nullable',
                    'integer',
                    Rule::in($this->categories->pluck('id')->all()),
                ],
                'paymentMethod' => [
                    'nullable',
                    'integer',
                    Rule::in($this->paymentMethods->pluck('id')->all()),
                ],
            ],
            [
                'dateFrom.required' => 'The start date is required.',
                'dateFrom.date_format' => 'The start date must be a valid date.',
                'dateTo.required' => 'The end date is required.',
                'dateTo.date_format' => 'The end date must be a valid date.',
                'dateTo.after_or_equal' => 'The end date must be on or after the start date.',
                'category.integer' => 'Please select a valid category.',
                'category.in' => 'Please select a valid category.',
                'paymentMethod.integer' => 'Please select a valid payment method.',
                'paymentMethod.in' => 'Please select a valid payment method.',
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

        return app(ExpenseReportService::class)->generate(
            storeId: (int) auth()->user()->store_id,
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            categoryId: $this->category !== ''
                ? (int) $this->category
                : null,
            paymentMethodId: $this->paymentMethod !== ''
                ? (int) $this->paymentMethod
                : null,
        );
    }

    #[Computed]
    public function expenses()
    {
        Gate::authorize('view-reports');

        if ($this->filterErrors !== []) {
            return null;
        }

        return app(ExpenseReportService::class)->expenses(
            storeId: (int) auth()->user()->store_id,
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            categoryId: $this->category !== ''
                ? (int) $this->category
                : null,
            paymentMethodId: $this->paymentMethod !== ''
                ? (int) $this->paymentMethod
                : null,
            perPage: 10,
        );
    }

    public function resetFilters(): void
    {
        $this->dateFrom = now()->startOfMonth()->toDateString();
        $this->dateTo = now()->toDateString();
        $this->category = '';
        $this->paymentMethod = '';

        $this->resetPage();
    }
};
?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    {{-- Page Header --}}
    <div>
        <h1 class="text-2xl font-semibold text-gray-900">
            Expense Report
        </h1>

        <p class="mt-1 text-sm text-gray-600">
            Review store expenses, category breakdowns, and payment methods.
        </p>
    </div>

    {{-- Filters --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <div>
                <label
                    for="expenseDateFrom"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    Start Date
                </label>

                <input
                    id="expenseDateFrom"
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
                    for="expenseDateTo"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    End Date
                </label>

                <input
                    id="expenseDateTo"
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
                    for="expenseCategory"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    Category
                </label>

                <select
                    id="expenseCategory"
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
                    for="expensePaymentMethod"
                    class="mb-1.5 block text-sm font-medium text-gray-700"
                >
                    Payment Method
                </label>

                <select
                    id="expensePaymentMethod"
                    wire:model.live="paymentMethod"
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">All Payment Methods</option>

                    @foreach ($this->paymentMethods as $item)
                        <option value="{{ $item->id }}">
                            {{ $item->name }}
                        </option>
                    @endforeach
                </select>

                @if (isset($this->filterErrors['paymentMethod']))
                    <p class="mt-1 text-xs text-red-600">
                        {{ $this->filterErrors['paymentMethod'][0] }}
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
        {{-- Expense Summary --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Total Expenses
                </p>

                <p class="mt-2 break-words text-2xl font-semibold text-red-700">
                    Rp{{ number_format($this->reportSummary['total_expenses'], 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Total expense amount for the selected filters
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Total Transactions
                </p>

                <p class="mt-2 text-2xl font-semibold text-gray-900">
                    {{ number_format($this->reportSummary['total_transactions'], 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Number of expense records
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-medium text-gray-600">
                    Average Expense
                </p>

                <p class="mt-2 break-words text-2xl font-semibold text-indigo-700">
                    Rp{{ number_format($this->reportSummary['average_expense'], 0, ',', '.') }}
                </p>

                <p class="mt-1 text-xs text-gray-500">
                    Average amount per expense record
                </p>
            </div>
        </div>

        {{-- Category Breakdown --}}
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-5 py-4">
                <h2 class="text-base font-semibold text-gray-900">
                    Category Breakdown
                </h2>

                <p class="mt-1 text-sm text-gray-600">
                    Expense totals grouped by category.
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Category
                            </th>

                            <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Transactions
                            </th>

                            <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Total Expenses
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-200">
                        @forelse ($this->reportSummary['categories'] as $item)
                            <tr
                                wire:key="expense-breakdown-{{ $item->expense_category_id }}"
                                class="hover:bg-gray-50"
                            >
                                <td class="px-5 py-4 text-sm font-medium text-gray-900">
                                    {{ $item->expenseCategory?->name ?? 'Unknown category' }}
                                </td>

                                <td class="px-5 py-4 text-right text-sm text-gray-700">
                                    {{ number_format((int) $item->total_transactions, 0, ',', '.') }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                    Rp{{ number_format((int) $item->total_expenses, 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-5 py-8 text-center text-sm text-gray-500">
                                    No category breakdown found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Expense Transactions --}}
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-5 py-4">
                <h2 class="text-base font-semibold text-gray-900">
                    Expense Transactions
                </h2>

                <p class="mt-1 text-sm text-gray-600">
                    Expense records matching the selected filters.
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="whitespace-nowrap px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Date
                            </th>

                            <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Category
                            </th>

                            <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Payment Method
                            </th>

                            <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Description
                            </th>

                            <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Created By
                            </th>

                            <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Amount
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-200">
                        @forelse ($this->expenses as $expense)
                            <tr
                                wire:key="expense-report-{{ $expense->id }}"
                                class="hover:bg-gray-50"
                            >
                                <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-700">
                                    {{ $expense->expense_date->format('d M Y') }}
                                </td>

                                <td class="px-5 py-4 text-sm font-medium text-gray-900">
                                    {{ $expense->expenseCategory?->name ?? 'Unknown category' }}
                                </td>

                                <td class="px-5 py-4 text-sm text-gray-700">
                                    {{ $expense->paymentMethod?->name ?? 'Unknown payment method' }}
                                </td>

                                <td class="px-5 py-4 text-sm text-gray-700">
                                    {{ $expense->description ?: '-' }}
                                </td>

                                <td class="px-5 py-4 text-sm text-gray-700">
                                    {{ $expense->creator?->name ?? '-' }}
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                    Rp{{ number_format($expense->amount, 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-12 text-center">
                                    <p class="text-sm font-medium text-gray-900">
                                        No expense report data found.
                                    </p>

                                    <p class="mt-1 text-sm text-gray-500">
                                        Try changing the date range or filters.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($this->expenses->hasPages())
                <div class="border-t border-gray-200 px-5 py-4">
                    {{ $this->expenses->links() }}
                </div>
            @endif
        </div>
    @else
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm text-gray-600">
                Select valid filters to view the expense report.
            </p>
        </div>
    @endif
</div>
