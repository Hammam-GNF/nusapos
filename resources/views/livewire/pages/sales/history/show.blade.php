<?php

use App\Models\Sale;
use App\Models\SalesReturnItem;
use App\Services\Sales\SalesReturnService;
use App\Support\NumberFormatter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Locked]
    public Sale $sale;

    public bool $showReturnForm = false;

    public string $returnReason = '';

    public array $returnItems = [];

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
                'salesReturns.user',
                'salesReturns.items.saleItem',
            ])
            ->firstOrFail();
    }

    private function formatRupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    private function formatQuantity(string $quantity): string
    {
        return NumberFormatter::quantity($quantity);
    }

    #[Computed]
    public function payment()
    {
        return $this->sale->payments->first();
    }

    #[Computed]
    public function canProcessReturn(): bool
    {
        return Gate::allows('process-sales-return')
            && in_array($this->sale->status, [
                Sale::STATUS_COMPLETED,
                Sale::STATUS_PARTIALLY_RETURNED,
            ], true);
    }

    #[Computed]
    public function remainingQuantities(): array
    {
        $returnedItems = $this->sale->salesReturns
            ->where('status', 'completed')
            ->flatMap(fn ($return) => $return->items)
            ->groupBy('sale_item_id');

        $remaining = [];

        foreach ($this->sale->items as $item) {
            $returnedQuantity = '0.000';

            foreach ($returnedItems->get($item->id, collect()) as $returnedItem) {
                $returnedQuantity = bcadd(
                    $returnedQuantity,
                    (string) $returnedItem->quantity,
                    3
                );
            }

            $remaining[$item->id] = bcsub(
                (string) $item->quantity,
                $returnedQuantity,
                3
            );
        }

        return $remaining;
    }

    public function openReturnForm(): void
    {
        Gate::authorize('process-sales-return');

        abort_unless($this->canProcessReturn, 403);

        $this->resetValidation();

        $this->returnReason = '';
        $this->returnItems = [];

        foreach ($this->remainingQuantities as $itemId => $quantity) {
            if (bccomp($quantity, '0', 3) <= 0) {
                continue;
            }

            $this->returnItems[$itemId] = [
                'quantity' => '',
                'stock_disposition' => SalesReturnItem::DISPOSITION_RESTOCK,
            ];
        }

        $this->showReturnForm = true;
    }

    public function closeReturnForm(): void
    {
        $this->reset([
            'showReturnForm',
            'returnReason',
            'returnItems',
        ]);

        $this->resetValidation();
    }

    public function processReturn(SalesReturnService $service): void
    {
        Gate::authorize('process-sales-return');

        $this->validate(
            [
                'returnReason' => ['required', 'string', 'max:2000'],
                'returnItems' => ['required', 'array'],
                'returnItems.*.quantity' => [
                    'nullable',
                    'regex:/^\d{1,11}(\.\d{1,3})?$/',
                ],
                'returnItems.*.stock_disposition' => [
                    'required',
                    'in:restock,damaged',
                ],
            ],
            [
                'returnReason.required' => 'The return reason is required.',
                'returnReason.string' => 'The return reason must be valid text.',
                'returnReason.max' => 'The return reason must not exceed 2,000 characters.',

                'returnItems.required' => 'Select at least one item to return.',
                'returnItems.array' => 'The return items are invalid.',

                'returnItems.*.quantity.regex' => 'Enter a valid return quantity with up to 3 decimal places.',

                'returnItems.*.stock_disposition.required' => 'Select a stock disposition.',
                'returnItems.*.stock_disposition.in' => 'The selected stock disposition is invalid.',
            ]
        );

        $items = [];

        foreach ($this->returnItems as $itemId => $input) {
            $quantity = (string) ($input['quantity'] ?? '');

            if ($quantity === '') {
                continue;
            }

            if (bccomp($quantity, '0', 3) <= 0) {
                $this->addError(
                    "returnItems.$itemId.quantity",
                    'Return quantity must be greater than zero.'
                );

                return;
            }

            $items[] = [
                'sale_item_id' => (int) $itemId,
                'quantity' => $quantity,
                'stock_disposition' => $input['stock_disposition'],
            ];
        }

        if ($items === []) {
            $this->addError(
                'returnItems',
                'Select at least one item to return.'
            );

            return;
        }

        try {
            $service->process(
                $this->sale,
                auth()->user(),
                $this->returnReason,
                $items
            );
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                if (preg_match('/^items\.(\d+)\.(.+)$/', $key, $matches)) {
                    $item = $items[(int) $matches[1]] ?? null;

                    if ($item !== null) {
                        $key = 'returnItems.'
                            .$item['sale_item_id']
                            .'.'.$matches[2];
                    }
                } elseif ($key === 'reason') {
                    $key = 'returnReason';
                } elseif ($key === 'items' || $key === 'sale') {
                    $key = 'returnItems';
                }

                foreach ($messages as $message) {
                    $this->addError($key, $message);
                }
            }

            return;
        }

        $this->sale->refresh()->load([
            'store',
            'user',
            'customer',
            'items',
            'payments.paymentMethod',
            'salesReturns.user',
            'salesReturns.items.saleItem',
        ]);

        unset($this->remainingQuantities);
        unset($this->canProcessReturn);
        unset($this->payment);

        $this->closeReturnForm();

        session()->flash(
            'success',
            'Sales return processed successfully.'
        );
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

        <div class="flex flex-wrap items-center gap-3">
            @if ($this->canProcessReturn)
                <button
                    type="button"
                    wire:click="openReturnForm"
                    class="inline-flex items-center justify-center rounded-lg bg-orange-600 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-orange-700"
                >
                    Process Return
                </button>
            @endif

            @if (in_array($sale->status, [
                Sale::STATUS_COMPLETED,
                Sale::STATUS_PARTIALLY_RETURNED,
                Sale::STATUS_RETURNED,
            ], true))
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
                            d="M6 9V3.75h12V9M6 18H4.5A1.5 1.5 0 0 1 3 16.5v-4.75A1.5 1.5 0 0 1 4.5 10.25h15a1.5 1.5 0 0 1 1.5 1.5v4.75a1.5 1.5 0 0 1-1.5 1.5H18M6 14.25h12v6H6v-6Z"
                        />
                    </svg>

                    Print Invoice
                </button>
            @endif
        </div>
    </div>

    @if (session()->has('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 print:hidden">
            <p class="text-sm font-medium text-green-700">
                {{ session('success') }}
            </p>
        </div>
    @endif

    @if ($showReturnForm && $this->canProcessReturn)
        <div class="rounded-xl border border-orange-200 bg-white shadow-sm print:hidden">
            <div class="border-b border-gray-200 px-5 py-4">
                <h2 class="text-lg font-semibold text-gray-900">
                    Process Sales Return
                </h2>

                <p class="mt-1 text-sm text-gray-600">
                    Select the items and quantities to return from this transaction.
                </p>
            </div>

            <form
                wire:submit="processReturn"
                class="space-y-5 p-5"
            >
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500">
                                    Product
                                </th>

                                <th class="px-4 py-3 text-right text-xs font-semibold uppercase text-gray-500">
                                    Sold
                                </th>

                                <th class="px-4 py-3 text-right text-xs font-semibold uppercase text-gray-500">
                                    Remaining
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500">
                                    Return Qty
                                </th>

                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500">
                                    Disposition
                                </th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-200">
                            @foreach ($sale->items as $item)
                                @if (isset($returnItems[$item->id]))
                                    <tr wire:key="return-item-{{ $item->id }}">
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

                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm font-medium text-gray-900">
                                            {{ $this->formatQuantity($this->remainingQuantities[$item->id]) }}
                                        </td>

                                        <td class="px-4 py-4">
                                            <input
                                                type="number"
                                                min="0.001"
                                                step="0.001"
                                                max="{{ $this->remainingQuantities[$item->id] }}"
                                                wire:model="returnItems.{{ $item->id }}.quantity"
                                                placeholder="0"
                                                class="w-28 rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                            />

                                            @error('returnItems.'.$item->id.'.quantity')
                                                <p class="mt-1 text-xs text-red-600">
                                                    {{ $message }}
                                                </p>
                                            @enderror
                                        </td>

                                        <td class="px-4 py-4">
                                            <select
                                                wire:model="returnItems.{{ $item->id }}.stock_disposition"
                                                class="rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                            >
                                                <option value="restock">Restock</option>
                                                <option value="damaged">Damaged</option>
                                            </select>

                                            @error('returnItems.'.$item->id.'.stock_disposition')
                                                <p class="mt-1 text-xs text-red-600">
                                                    {{ $message }}
                                                </p>
                                            @enderror
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @error('returnItems')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div>
                    <label for="returnReason" class="mb-1.5 block text-sm font-medium text-gray-700">
                        Return Reason
                    </label>

                    <textarea
                        id="returnReason"
                        wire:model="returnReason"
                        rows="3"
                        maxlength="2000"
                        placeholder="Enter the reason for this return..."
                        class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    ></textarea>

                    @error('returnReason')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="rounded-lg bg-gray-50 px-4 py-3 text-sm text-gray-600">
                    <p>
                        <strong>Restock:</strong> Returned items are added back to inventory.
                    </p>

                    <p class="mt-1">
                        <strong>Damaged:</strong> Returned items are recorded without increasing inventory.
                    </p>

                    <p class="mt-2">
                        Leave the quantity blank for items that are not being returned.
                        Refund payments must be handled separately.
                    </p>
                </div>

                <div class="flex flex-wrap justify-end gap-3">
                    <button
                        type="button"
                        wire:click="closeReturnForm"
                        class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        wire:confirm="Confirm this sales return? Completed returns cannot be edited or deleted."
                        wire:loading.attr="disabled"
                        wire:target="processReturn"
                        class="rounded-lg bg-orange-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-700 disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="processReturn">
                            Confirm Return
                        </span>

                        <span wire:loading wire:target="processReturn">
                            Processing...
                        </span>
                    </button>
                </div>
            </form>
        </div>
    @endif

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
                    @switch($sale->status)
                        @case(Sale::STATUS_COMPLETED)
                            <span class="inline-flex rounded-full bg-green-100 px-3 py-1.5 text-sm font-medium text-green-700">
                                Completed
                            </span>
                            @break

                        @case(Sale::STATUS_PARTIALLY_RETURNED)
                            <span class="inline-flex rounded-full bg-orange-100 px-3 py-1.5 text-sm font-medium text-orange-700">
                                Partially Returned
                            </span>
                            @break

                        @case(Sale::STATUS_RETURNED)
                            <span class="inline-flex rounded-full bg-red-100 px-3 py-1.5 text-sm font-medium text-red-700">
                                Returned
                            </span>
                            @break

                        @case(Sale::STATUS_DRAFT)
                            <span class="inline-flex rounded-full bg-yellow-100 px-3 py-1.5 text-sm font-medium text-yellow-700">
                                Draft
                            </span>
                            @break

                        @default
                            <span class="inline-flex rounded-full bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700">
                                Unknown
                            </span>
                    @endswitch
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

            @if ($sale->salesReturns->isNotEmpty())
                <div class="rounded-xl border border-gray-200 bg-white shadow-sm print:hidden">
                    <div class="border-b border-gray-200 px-5 py-4">
                        <h2 class="text-lg font-semibold text-gray-900">
                            Sales Return History
                        </h2>

                        <p class="mt-1 text-sm text-gray-600">
                            Recorded returns for this transaction.
                        </p>
                    </div>

                    <div class="space-y-4 p-5">
                        @foreach ($sale->salesReturns->sortByDesc('id') as $return)
                            <div
                                wire:key="sales-return-{{ $return->id }}"
                                class="rounded-lg border border-gray-200 p-4"
                            >
                                <div class="flex flex-col gap-3 sm:flex-row sm:justify-between">
                                    <div>
                                        <p class="break-all text-sm font-semibold text-gray-900">
                                            {{ $return->return_number }}
                                        </p>

                                        <p class="mt-1 text-xs text-gray-500">
                                            {{ $return->return_date->format('d M Y H:i') }}
                                            · Processed by {{ $return->user->name }}
                                        </p>
                                    </div>

                                    <p class="text-base font-semibold text-gray-900">
                                        {{ $this->formatRupiah($return->total_amount) }}
                                    </p>
                                </div>

                                <div class="mt-4">
                                    <p class="text-xs font-semibold uppercase text-gray-500">
                                        Reason
                                    </p>

                                    <p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ $return->reason }}</p>
                                </div>

                                <div class="mt-4 overflow-x-auto">
                                    <table class="min-w-full divide-y divide-gray-200">
                                        <thead class="bg-gray-50">
                                            <tr>
                                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500">
                                                    Product
                                                </th>

                                                <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500">
                                                    Qty
                                                </th>

                                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500">
                                                    Disposition
                                                </th>

                                                <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500">
                                                    Subtotal
                                                </th>
                                            </tr>
                                        </thead>

                                        <tbody class="divide-y divide-gray-200">
                                            @foreach ($return->items as $returnItem)
                                                <tr wire:key="sales-return-item-{{ $returnItem->id }}">
                                                    <td class="px-3 py-3 text-sm text-gray-900">
                                                        {{ $returnItem->saleItem->product_name }}
                                                    </td>

                                                    <td class="px-3 py-3 text-right text-sm text-gray-700">
                                                        {{ $this->formatQuantity($returnItem->quantity) }}
                                                    </td>

                                                    <td class="px-3 py-3 text-sm text-gray-700">
                                                        {{ ucfirst($returnItem->stock_disposition) }}
                                                    </td>

                                                    <td class="whitespace-nowrap px-3 py-3 text-right text-sm text-gray-900">
                                                        {{ $this->formatRupiah($returnItem->subtotal) }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>

                                <p class="mt-3 text-xs text-gray-500">
                                    Return total includes the proportional allocation of the original transaction discount and tax.
                                </p>
                            </div>
                        @endforeach
                    </div>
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
