<?php

use App\Models\Customer;
use App\Models\Sale;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Locked]
    public Customer $customer;

    public function mount(Customer $customer): void
    {
        $this->customer = $customer;
    }

    /**
     * Format monetary values as Indonesian Rupiah.
     */
    private function formatRupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    /**
     * Retrieve customer information and store-scoped sales history.
     */
    public function with(): array
    {
        $salesQuery = Sale::query()
            ->where('customer_id', $this->customer->id)
            ->where('store_id', auth()->user()->store_id);

        $transactionCount = (clone $salesQuery)->count();

        $completedSalesTotal = (clone $salesQuery)
            ->where('status', Sale::STATUS_COMPLETED)
            ->sum('total_amount');

        $sales = (clone $salesQuery)
            ->with('user')
            ->latest('transaction_date')
            ->latest('id')
            ->paginate(10);

        return [
            'transactionCount' => $transactionCount,
            'completedSalesTotal' => $completedSalesTotal,
            'sales' => $sales,
        ];
    }
};
?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <a
            href="{{ route('customers.index') }}"
            wire:navigate
            class="inline-flex items-center gap-2 text-sm font-medium text-gray-500 transition hover:text-indigo-600"
        >
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M15 18l-6-6 6-6"
                />
            </svg>

            Back to Customers
        </a>

        <div class="mt-3">
            <h1 class="text-2xl font-semibold text-gray-900">
                Customer Detail
            </h1>

            <p class="mt-1 text-sm text-gray-600">
                View customer information and transaction history.
            </p>
        </div>
    </div>

    {{-- Customer Information --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 class="text-xl font-semibold text-gray-900">
                    {{ $customer->name }}
                </h2>

                <p class="mt-1 text-sm text-gray-500">
                    Customer ID: #{{ $customer->id }}
                </p>
            </div>

            <a
                href="{{ route('customers.index') }}"
                wire:navigate
                class="inline-flex items-center justify-center rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
            >
                Back to Customer Management
            </a>
        </div>

        <div class="mt-6 grid grid-cols-1 gap-5 border-t border-gray-100 pt-6 sm:grid-cols-2">

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Phone Number
                </p>

                <p class="mt-2 text-sm text-gray-900">
                    {{ $customer->phone ?: 'Not provided' }}
                </p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Email Address
                </p>

                <p class="mt-2 break-all text-sm text-gray-900">
                    {{ $customer->email ?: 'Not provided' }}
                </p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Address
                </p>

                <p class="mt-2 whitespace-pre-line text-sm text-gray-900">
                    {{ $customer->address ?: 'Not provided' }}
                </p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Notes
                </p>

                <p class="mt-2 whitespace-pre-line text-sm text-gray-900">
                    {{ $customer->notes ?: 'No additional notes' }}
                </p>
            </div>

        </div>
    </div>

    {{-- Transaction Summary --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">
                Total Transactions
            </p>

            <p class="mt-2 text-2xl font-semibold text-gray-900">
                {{ number_format($transactionCount, 0, ',', '.') }}
            </p>

            <p class="mt-1 text-xs text-gray-500">
                Includes all transaction statuses.
            </p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">
                Completed Sales
            </p>

            <p class="mt-2 text-2xl font-semibold text-gray-900">
                {{ $this->formatRupiah((int) $completedSalesTotal) }}
            </p>

            <p class="mt-1 text-xs text-gray-500">
                Total value of completed transactions.
            </p>
        </div>

    </div>

    {{-- Transaction History --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="border-b border-gray-200 px-5 py-4">
            <h2 class="text-lg font-semibold text-gray-900">
                Transaction History
            </h2>

            <p class="mt-1 text-sm text-gray-500">
                Transactions associated with this customer in your store.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Invoice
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

                    @forelse ($sales as $sale)
                        <tr wire:key="customer-sale-{{ $sale->id }}">

                            <td class="whitespace-nowrap px-5 py-4">
                                <span class="text-sm font-medium text-gray-900">
                                    {{ $sale->invoice_number }}
                                </span>
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-600">
                                {{ $sale->transaction_date->format('d M Y H:i') }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-sm text-gray-600">
                                {{ $sale->user->name }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-right text-sm font-medium text-gray-900">
                                {{ $this->formatRupiah($sale->total_amount) }}
                            </td>

                            <td class="whitespace-nowrap px-5 py-4 text-center">
                                @if ($sale->status === Sale::STATUS_COMPLETED)
                                    <span class="inline-flex rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-700">
                                        Completed
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-yellow-100 px-2.5 py-1 text-xs font-medium text-yellow-700">
                                        Draft
                                    </span>
                                @endif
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
                            <td colspan="6" class="px-5 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No transactions found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    This customer has no transactions in your store yet.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        @if ($sales->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $sales->links() }}
            </div>
        @endif

    </div>

</div>
