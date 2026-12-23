<?php

use App\Models\Sale;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Locked]
    public Sale $sale;

    public function mount(Sale $sale): void
    {
        $user = auth()->user();

        $isManager = $user->hasRole('owner')
            || $user->hasRole('admin');

        $query = Sale::query()
            ->whereKey($sale->id)
            ->where('store_id', $user->store_id);

        if (! $isManager) {
            $query->where('user_id', $user->id);
        }

        $this->sale = $query
            ->with([
                'store',
                'user',
                'customer',
                'items',
                'payments.paymentMethod',
            ])
            ->firstOrFail();
    }

    private function formatRupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    private function formatQuantity(string $quantity): string
    {
        $formatted = number_format(
            (float) $quantity,
            3,
            ',',
            '.'
        );

        return rtrim(rtrim($formatted, '0'), ',');
    }

    #[Computed]
    public function payment()
    {
        return $this->sale->payments->first();
    }
};
?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between print:hidden">
        <div>
            <a
                href="{{ route('pos.sales.index') }}"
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

                Back to Sales History
            </a>

            <h1 class="mt-3 text-2xl font-semibold text-gray-900">
                Sales Detail
            </h1>

            <p class="mt-1 text-sm text-gray-600">
                View transaction information and payment details.
            </p>
        </div>

        @if ($sale->status === Sale::STATUS_COMPLETED)
            <button
                type="button"
                onclick="window.print()"
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-indigo-700"
            >
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="1.8"
                        d="M6 9V3.75h12V9M6 18H4.5A1.5 1.5 0 0 1 3 16.5v-6A1.5 1.5 0 0 1 4.5 9h15a1.5 1.5 0 0 1 1.5 1.5v6a1.5 1.5 0 0 1-1.5 1.5H18M6 14.25h12v6H6v-6Z"
                    />
                </svg>

                Print Invoice
            </button>
        @endif
    </div>

    {{-- Invoice --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm print:overflow-visible print:rounded-none print:border-0 print:shadow-none">
        {{-- Invoice Header --}}
        <div class="border-b border-gray-200 px-5 py-6 sm:px-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-sm font-medium uppercase tracking-wider text-gray-500">
                        Invoice
                    </p>

                    <h2 class="mt-2 break-all text-xl font-bold text-gray-900">
                        {{ $sale->invoice_number }}
                    </h2>

                    <p class="mt-2 text-sm text-gray-500">
                        NusaPOS Sales Transaction
                    </p>
                </div>

                <div>
                    @if ($sale->status === Sale::STATUS_COMPLETED)
                        <span class="inline-flex rounded-full bg-green-100 px-3 py-1.5 text-sm font-medium text-green-700 print:border print:border-green-700 print:bg-transparent">
                            Completed
                        </span>
                    @else
                        <span class="inline-flex rounded-full bg-yellow-100 px-3 py-1.5 text-sm font-medium text-yellow-700 print:border print:border-yellow-700 print:bg-transparent">
                            Draft
                        </span>
                    @endif
                </div>
            </div>
        </div>

        {{-- Transaction Information --}}
        <div class="grid grid-cols-1 gap-6 border-b border-gray-200 px-5 py-6 sm:grid-cols-2 sm:px-8">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Transaction Date
                </p>

                <p class="mt-2 text-sm font-medium text-gray-900">
                    {{ $sale->transaction_date->format('d F Y, H:i') }}
                </p>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Cashier
                </p>

                <p class="mt-2 text-sm font-medium text-gray-900">
                    {{ $sale->user->name }}
                </p>
            </div>

            @if ($sale->completed_at)
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                        Completed At
                    </p>

                    <p class="mt-2 text-sm font-medium text-gray-900">
                        {{ $sale->completed_at->format('d F Y, H:i') }}
                    </p>
                </div>
            @endif

            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Transaction Status
                </p>

                <p class="mt-2 text-sm font-medium capitalize text-gray-900">
                    {{ $sale->status }}
                </p>
            </div>
        </div>

        {{-- Customer Information --}}
        <div class="border-b border-gray-200 px-5 py-6 sm:px-8">
            <h3 class="mb-4 text-base font-semibold text-gray-900">
                Customer Information
            </h3>

            @if ($sale->customer)
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Customer Name
                        </p>

                        <p class="mt-2 text-sm font-medium text-gray-900">
                            {{ $sale->customer->name }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Phone Number
                        </p>

                        <p class="mt-2 text-sm font-medium text-gray-900">
                            {{ $sale->customer->phone ?: '-' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Email
                        </p>

                        <p class="mt-2 text-sm font-medium text-gray-900">
                            {{ $sale->customer->email ?: '-' }}
                        </p>
                    </div>
                </div>
            @else
                <p class="text-sm font-medium text-gray-500">
                    Walk-in Customer
                </p>
            @endif
        </div>

        {{-- Items --}}
        <div class="px-5 py-6 sm:px-8">
            <h3 class="mb-4 text-base font-semibold text-gray-900">
                Transaction Items
            </h3>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Product
                            </th>

                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Qty
                            </th>

                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Unit Price
                            </th>

                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Subtotal
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-200">
                        @forelse ($sale->items as $item)
                            <tr wire:key="sale-item-{{ $item->id }}">
                                <td class="px-4 py-4">
                                    <p class="text-sm font-medium text-gray-900">
                                        {{ $item->product_name }}
                                    </p>

                                    <p class="mt-1 text-xs text-gray-500">
                                        SKU: {{ $item->sku }}
                                    </p>
                                </td>

                                <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">
                                    {{ $this->formatQuantity($item->quantity) }}
                                </td>

                                <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">
                                    {{ $this->formatRupiah($item->unit_price) }}
                                </td>

                                <td class="whitespace-nowrap px-4 py-4 text-right text-sm font-medium text-gray-900">
                                    {{ $this->formatRupiah($item->subtotal) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-sm text-gray-500">
                                    No items in this transaction.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Summary --}}
        <div class="border-t border-gray-200 bg-gray-50 px-5 py-6 sm:px-8">
            <div class="ml-auto max-w-sm space-y-3">
                <div class="flex justify-between gap-4 text-sm">
                    <span class="text-gray-600">Subtotal</span>

                    <span class="font-medium text-gray-900">
                        {{ $this->formatRupiah($sale->subtotal) }}
                    </span>
                </div>

                <div class="flex justify-between gap-4 text-sm">
                    <span class="text-gray-600">Discount</span>

                    <span class="font-medium text-gray-900">
                        @if ($sale->discount_amount > 0)
                            -{{ $this->formatRupiah($sale->discount_amount) }}
                        @else
                            {{ $this->formatRupiah(0) }}
                        @endif
                    </span>
                </div>

                <div class="flex justify-between gap-4 text-sm">
                    <span class="text-gray-600">Tax</span>

                    <span class="font-medium text-gray-900">
                        {{ $this->formatRupiah($sale->tax_amount) }}
                    </span>
                </div>

                <div class="border-t border-gray-300 pt-3">
                    <div class="flex justify-between gap-4">
                        <span class="text-base font-semibold text-gray-900">
                            Total
                        </span>

                        <span class="text-lg font-bold text-gray-900">
                            {{ $this->formatRupiah($sale->total_amount) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Payment Information --}}
        <div class="border-t border-gray-200 px-5 py-6 sm:px-8">
            <h3 class="mb-4 text-base font-semibold text-gray-900">
                Payment Information
            </h3>

            @if ($this->payment)
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Payment Method
                        </p>

                        <p class="mt-2 text-sm font-medium text-gray-900">
                            {{ $this->payment->paymentMethod?->name ?? 'Unknown' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Payment Status
                        </p>

                        <p class="mt-2 text-sm font-medium capitalize text-gray-900">
                            {{ $this->payment->status }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Amount Paid
                        </p>

                        <p class="mt-2 text-sm font-medium text-gray-900">
                            {{ $this->formatRupiah($this->payment->amount) }}
                        </p>
                    </div>

                    @if ($this->payment->paymentMethod?->code === 'cash')
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Cash Received
                            </p>

                            <p class="mt-2 text-sm font-medium text-gray-900">
                                {{ $this->formatRupiah($this->payment->received_amount) }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Change
                            </p>

                            <p class="mt-2 text-sm font-semibold text-green-700">
                                {{ $this->formatRupiah($this->payment->change_amount) }}
                            </p>
                        </div>
                    @elseif ($this->payment->reference_number)
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Reference Number
                            </p>

                            <p class="mt-2 break-all text-sm font-medium text-gray-900">
                                {{ $this->payment->reference_number }}
                            </p>
                        </div>
                    @endif

                    @if ($this->payment->paid_at)
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                                Paid At
                            </p>

                            <p class="mt-2 text-sm font-medium text-gray-900">
                                {{ $this->payment->paid_at->format('d F Y, H:i') }}
                            </p>
                        </div>
                    @endif
                </div>
            @else
                <div class="rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 print:border-gray-300 print:bg-transparent">
                    <p class="text-sm font-medium text-yellow-800 print:text-gray-700">
                        This transaction has not been paid yet.
                    </p>

                    <p class="mt-1 text-xs text-yellow-700 print:text-gray-600">
                        Payment information will be available after checkout.
                    </p>
                </div>
            @endif
        </div>

        {{-- Footer --}}
        <div class="border-t border-gray-200 px-5 py-5 text-center sm:px-8">
            <p class="text-xs text-gray-500">
                Thank you for your transaction.
            </p>

            <p class="mt-1 text-xs text-gray-400">
                Generated by NusaPOS
            </p>
        </div>
    </div>
</div>
