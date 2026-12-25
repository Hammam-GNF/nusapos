<?php

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public string $expenseCategoryId = '';

    public string $paymentMethodId = '';

    public string $expenseDate = '';

    public string $amount = '';

    public string $description = '';

    public string $filterCategory = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public function mount(): void
    {
        Gate::authorize('manage-expenses');

        $this->expenseDate = now()->toDateString();
    }

    protected function rules(): array
    {
        $storeId = auth()->user()->store_id;

        return [
            'expenseCategoryId' => [
                'required',
                'integer',
                Rule::exists('expense_categories', 'id')
                    ->where('store_id', $storeId)
                    ->where('is_active', true),
            ],

            'paymentMethodId' => [
                'required',
                'integer',
                Rule::exists('payment_methods', 'id')
                    ->where('is_active', true),
            ],

            'expenseDate' => [
                'required',
                'date',
                'before_or_equal:today',
            ],

            'amount' => [
                'required',
                'integer',
                'min:1',
                'max:999999999999',
            ],

            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'expenseCategoryId.required' =>
                'Please select an expense category.',

            'expenseCategoryId.integer' =>
                'The selected expense category is invalid.',

            'expenseCategoryId.exists' =>
                'The selected expense category is unavailable.',

            'paymentMethodId.required' =>
                'Please select a payment method.',

            'paymentMethodId.integer' =>
                'The selected payment method is invalid.',

            'paymentMethodId.exists' =>
                'The selected payment method is unavailable.',

            'expenseDate.required' =>
                'Expense date is required.',

            'expenseDate.date' =>
                'Please enter a valid expense date.',

            'expenseDate.before_or_equal' =>
                'Expense date cannot be in the future.',

            'amount.required' =>
                'Expense amount is required.',

            'amount.integer' =>
                'Expense amount must be a whole number.',

            'amount.min' =>
                'Expense amount must be at least Rp1.',

            'amount.max' =>
                'Expense amount exceeds the allowed limit.',

            'description.string' =>
                'Description must be valid text.',

            'description.max' =>
                'Description must not exceed 1000 characters.',
        ];
    }

    public function updatedFilterCategory(): void
    {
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
            'filterCategory',
            'dateFrom',
            'dateTo',
        ]);

        $this->resetPage();
    }

    public function save(): void
    {
        Gate::authorize('manage-expenses');

        $this->description = trim($this->description);

        $validated = $this->validate();

        $user = auth()->user();

        Expense::create([
            'store_id' => $user->store_id,
            'expense_category_id' => $validated['expenseCategoryId'],
            'payment_method_id' => $validated['paymentMethodId'],
            'created_by' => $user->id,
            'expense_date' => $validated['expenseDate'],
            'amount' => $validated['amount'],
            'description' => $validated['description'] !== ''
                ? $validated['description']
                : null,
        ]);

        $this->reset([
            'expenseCategoryId',
            'paymentMethodId',
            'amount',
            'description',
        ]);

        $this->expenseDate = now()->toDateString();

        $this->resetValidation();
        $this->resetFilters();

        session()->flash(
            'success',
            'Expense recorded successfully.'
        );
    }

    public function with(): array
    {
        Gate::authorize('manage-expenses');

        $storeId = auth()->user()->store_id;

        $categories = ExpenseCategory::query()
            ->where('store_id', $storeId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $filterCategories = ExpenseCategory::query()
            ->where('store_id', $storeId)
            ->orderBy('name')
            ->get();

        $paymentMethods = PaymentMethod::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $expenses = Expense::query()
            ->where('store_id', $storeId)
            ->with([
                'expenseCategory',
                'paymentMethod',
                'creator',
            ])
            ->when(
                $this->filterCategory !== '',
                fn ($query) => $query->where(
                    'expense_category_id',
                    $this->filterCategory
                )
            )
            ->when(
                $this->dateFrom !== '',
                fn ($query) => $query->whereDate(
                    'expense_date',
                    '>=',
                    $this->dateFrom
                )
            )
            ->when(
                $this->dateTo !== '',
                fn ($query) => $query->whereDate(
                    'expense_date',
                    '<=',
                    $this->dateTo
                )
            )
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate(10);

        return [
            'categories' => $categories,
            'filterCategories' => $filterCategories,
            'paymentMethods' => $paymentMethods,
            'expenses' => $expenses,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Expense Management
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Record and review operational expenses for the current store.
        </p>
    </div>

    {{-- Flash Message --}}
    @if (session('success'))
        <div
            class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700"
            role="status"
        >
            {{ session('success') }}
        </div>
    @endif

    {{-- Expense Form --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Record Expense
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Enter the details of a store expense.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            <div class="grid gap-5 md:grid-cols-2">

                {{-- Expense Category --}}
                <div>
                    <x-input-label
                        for="expenseCategoryId"
                        value="Expense Category"
                    />

                    <select
                        wire:model="expenseCategoryId"
                        id="expenseCategoryId"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        required
                    >
                        <option value="">Select Category</option>

                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>

                    <x-input-error
                        :messages="$errors->get('expenseCategoryId')"
                        class="mt-2"
                    />

                    @if ($categories->isEmpty())
                        <p class="mt-2 text-sm text-amber-700">
                            No active expense categories available.
                        </p>
                    @endif
                </div>

                {{-- Expense Date --}}
                <div>
                    <x-input-label
                        for="expenseDate"
                        value="Expense Date"
                    />

                    <x-text-input
                        wire:model="expenseDate"
                        id="expenseDate"
                        type="date"
                        class="mt-1 block w-full"
                        :max="now()->toDateString()"
                        required
                    />

                    <x-input-error
                        :messages="$errors->get('expenseDate')"
                        class="mt-2"
                    />
                </div>

                {{-- Amount --}}
                <div>
                    <x-input-label
                        for="amount"
                        value="Amount (IDR)"
                    />

                    <x-text-input
                        wire:model="amount"
                        id="amount"
                        type="number"
                        min="1"
                        step="1"
                        class="mt-1 block w-full"
                        placeholder="Example: 250000"
                        required
                    />

                    <x-input-error
                        :messages="$errors->get('amount')"
                        class="mt-2"
                    />
                </div>

                {{-- Payment Method --}}
                <div>
                    <x-input-label
                        for="paymentMethodId"
                        value="Payment Method"
                    />

                    <select
                        wire:model="paymentMethodId"
                        id="paymentMethodId"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        required
                    >
                        <option value="">Select Payment Method</option>

                        @foreach ($paymentMethods as $method)
                            <option value="{{ $method->id }}">
                                {{ $method->name }}
                            </option>
                        @endforeach
                    </select>

                    <x-input-error
                        :messages="$errors->get('paymentMethodId')"
                        class="mt-2"
                    />

                    @if ($paymentMethods->isEmpty())
                        <p class="mt-2 text-sm text-amber-700">
                            No active payment methods available.
                        </p>
                    @endif
                </div>

            </div>

            {{-- Description --}}
            <div>
                <x-input-label
                    for="description"
                    value="Description (Optional)"
                />

                <textarea
                    wire:model="description"
                    id="description"
                    rows="3"
                    maxlength="1000"
                    placeholder="Enter expense description"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                ></textarea>

                <x-input-error
                    :messages="$errors->get('description')"
                    class="mt-2"
                />
            </div>

            <div class="flex justify-end border-t border-gray-200 pt-5">
                <x-primary-button
                    wire:loading.attr="disabled"
                    wire:target="save"
                    :disabled="$categories->isEmpty() || $paymentMethods->isEmpty()"
                >
                    <span wire:loading.remove wire:target="save">
                        Record Expense
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </x-primary-button>
            </div>

        </form>
    </div>

    {{-- Expense History --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="border-b border-gray-200 p-5">

            <h3 class="text-lg font-semibold text-gray-900">
                Expense History
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Review recorded expenses for the current store.
            </p>

            {{-- Filters --}}
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">

                <div>
                    <x-input-label
                        for="filterCategory"
                        value="Category"
                    />

                    <select
                        wire:model.live="filterCategory"
                        id="filterCategory"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">All Categories</option>

                        @foreach ($filterCategories as $category)
                            <option value="{{ $category->id }}">
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <x-input-label
                        for="dateFrom"
                        value="Date From"
                    />

                    <x-text-input
                        wire:model.live="dateFrom"
                        id="dateFrom"
                        type="date"
                        class="mt-1 block w-full"
                    />
                </div>

                <div>
                    <x-input-label
                        for="dateTo"
                        value="Date To"
                    />

                    <x-text-input
                        wire:model.live="dateTo"
                        id="dateTo"
                        type="date"
                        class="mt-1 block w-full"
                    />
                </div>

            </div>

            <div class="mt-3 flex justify-end">
                <x-secondary-button
                    type="button"
                    wire:click="resetFilters"
                >
                    Reset Filters
                </x-secondary-button>
            </div>

        </div>

        {{-- Expense Table --}}
        <div class="overflow-x-auto">

            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        @foreach ([
                            'Date',
                            'Category',
                            'Payment Method',
                            'Amount',
                            'Recorded By',
                            'Description',
                        ] as $heading)
                            <th class="whitespace-nowrap px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                {{ $heading }}
                            </th>
                        @endforeach
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">

                    @forelse ($expenses as $expense)
                        <tr wire:key="expense-{{ $expense->id }}">

                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $expense->expense_date->format('d M Y') }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900">
                                {{ $expense->expenseCategory?->name ?? '-' }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $expense->paymentMethod?->name ?? '-' }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">
                                Rp{{ number_format($expense->amount, 0, ',', '.') }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $expense->creator?->name ?? '-' }}
                            </td>

                            <td class="px-6 py-4 text-sm text-gray-600">
                                {{ $expense->description ?? '-' }}
                            </td>

                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No expenses found.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>

            </table>

        </div>

        @if ($expenses->hasPages())
            <div class="border-t border-gray-200 p-5">
                {{ $expenses->links() }}
            </div>
        @endif

    </div>

</div>
