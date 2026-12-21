<?php

use App\Models\Purchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component {
    public Purchase $purchase;

    public function mount(Purchase $purchase): void
    {
        $this->loadPurchase($purchase->id);
    }

    private function loadPurchase(int $purchaseId): void
    {
        $this->purchase = Purchase::query()
            ->where('store_id', auth()->user()->store_id)
            ->with([
                'supplier',
                'user',
                'items',
                'goodsReceipts.user',
            ])
            ->findOrFail($purchaseId);
    }

    public function markAsOrdered(): void
    {
        Gate::authorize('manage-procurement');

        DB::transaction(function (): void {
            $purchase = Purchase::query()
                ->where('store_id', auth()->user()->store_id)
                ->lockForUpdate()
                ->findOrFail($this->purchase->id);

            if ($purchase->status !== 'draft') {
                throw ValidationException::withMessages([
                    'purchase' => 'Only draft purchase orders can be marked as ordered.',
                ]);
            }

            $purchase->update([
                'status' => 'ordered',
            ]);
        }, 3);

        $this->loadPurchase($this->purchase->id);

        session()->flash(
            'success',
            'Purchase order has been marked as ordered.'
        );
    }

    public function cancelPurchaseOrder(): void
    {
        Gate::authorize('manage-procurement');

        DB::transaction(function (): void {
            $purchase = Purchase::query()
                ->where('store_id', auth()->user()->store_id)
                ->lockForUpdate()
                ->findOrFail($this->purchase->id);

            if (! in_array($purchase->status, ['draft', 'ordered'], true)) {
                throw ValidationException::withMessages([
                    'purchase' => 'Only draft or ordered purchase orders can be cancelled.',
                ]);
            }

            if ($purchase->goodsReceipts()->exists()) {
                throw ValidationException::withMessages([
                    'purchase' => 'Purchase orders with goods receipts cannot be cancelled.',
                ]);
            }

            $purchase->update([
                'status' => 'cancelled',
            ]);
        }, 3);

        $this->loadPurchase($this->purchase->id);

        session()->flash(
            'success',
            'Purchase order has been cancelled.'
        );
    }

    public function with(): array
    {
        return [
            'purchase' => $this->purchase,
        ];
    }

    public function getStatusLabelProperty(): string
    {
        return match ($this->purchase->status) {
            'draft' => 'Draft',
            'ordered' => 'Ordered',
            'partially_received' => 'Partially Received',
            'received' => 'Received',
            'cancelled' => 'Cancelled',
            default => ucfirst($this->purchase->status),
        };
    }

    public function getStatusClassesProperty(): string
    {
        return match ($this->purchase->status) {
            'draft' => 'bg-gray-100 text-gray-700',
            'ordered' => 'bg-blue-100 text-blue-700',
            'partially_received' => 'bg-amber-100 text-amber-700',
            'received' => 'bg-green-100 text-green-700',
            'cancelled' => 'bg-red-100 text-red-700',
            default => 'bg-gray-100 text-gray-700',
        };
    }
}; ?>

<div
    class="space-y-6 p-4 sm:p-6 lg:p-8"
    x-data="{
        confirmationOpen: false,
        confirmationAction: null,

        openConfirmation(action) {
            this.confirmationAction = action;
            this.confirmationOpen = true;
        },

        closeConfirmation() {
            this.confirmationOpen = false;
            this.confirmationAction = null;
        }
    }"
    @keydown.window="if ($event.key === 'Escape') closeConfirmation()"
>

    {{-- Page Heading --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <a
                href="{{ route('procurement.purchases.index') }}"
                wire:navigate
                class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
            >
                &larr; Back to Purchase Orders
            </a>

            <h2 class="mt-2 text-2xl font-semibold text-gray-900">
                Purchase Order Details
            </h2>

            <p class="mt-1 text-sm text-gray-600">
                {{ $purchase->purchase_number }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">

            @if ($purchase->status === 'draft')
                <a
                    href="{{ route('procurement.purchases.edit', $purchase->id) }}"
                    wire:navigate
                    class="inline-flex items-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                >
                    Edit Purchase Order
                </a>
            @endif

            @if (in_array($purchase->status, ['ordered', 'partially_received'], true))
                <a
                    href="{{ route('procurement.purchases.receive', $purchase->id) }}"
                    wire:navigate
                    class="inline-flex items-center rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-green-700"
                >
                    Receive Goods
                </a>
            @endif

            <span class="inline-flex w-fit items-center rounded-full px-3 py-1 text-sm font-medium {{ $this->statusClasses }}">
                {{ $this->statusLabel }}
            </span>

        </div>

    </div>

    {{-- Flash Message --}}
    @if (session()->has('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('success') }}
        </div>
    @endif

    {{-- Validation Error --}}
    @error('purchase')
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $message }}
        </div>
    @enderror

    {{-- Purchase Order Actions --}}
    @if (in_array($purchase->status, ['draft', 'ordered'], true))
        <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">

            <h3 class="text-base font-semibold text-gray-900">
                Purchase Order Actions
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Manage the current purchase order status.
            </p>

            <div class="mt-4 flex flex-col gap-3 sm:flex-row">

                @if ($purchase->status === 'draft')
                    <button
                        type="button"
                        @click="openConfirmation('ordered')"
                        class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-indigo-700"
                    >
                        Mark as Ordered
                    </button>
                @endif

                <button
                    type="button"
                    @click="openConfirmation('cancel')"
                    class="inline-flex items-center justify-center rounded-lg border border-red-300 bg-white px-4 py-2.5 text-sm font-medium text-red-700 transition hover:bg-red-50"
                >
                    Cancel Purchase Order
                </button>

            </div>

            @if ($purchase->status === 'ordered')
                <p class="mt-3 text-xs text-gray-500">
                    This purchase order has been marked as ordered.
                    It cannot be cancelled after goods receiving has started.
                </p>
            @endif

        </section>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">

        {{-- Main Content --}}
        <div class="space-y-6 lg:col-span-2">

            {{-- Purchase Order Information --}}
            <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="mb-5">
                    <h3 class="text-lg font-semibold text-gray-900">
                        Purchase Order Information
                    </h3>

                    <p class="mt-1 text-sm text-gray-500">
                        General information about this purchase order.
                    </p>
                </div>

                <dl class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    <div>
                        <dt class="text-sm text-gray-500">
                            PO Number
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $purchase->purchase_number }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-sm text-gray-500">
                            Purchase Date
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $purchase->purchase_date->format('d M Y') }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-sm text-gray-500">
                            Supplier
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $purchase->supplier->name }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-sm text-gray-500">
                            Created By
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $purchase->user->name }}
                        </dd>
                    </div>

                </dl>

                @if ($purchase->notes)
                    <div class="mt-5 border-t border-gray-200 pt-4">
                        <dt class="text-sm text-gray-500">
                            Notes
                        </dt>

                        <dd class="mt-1 whitespace-pre-line text-sm text-gray-900">
                            {{ $purchase->notes }}
                        </dd>
                    </div>
                @endif

            </section>

            {{-- Purchase Items --}}
            <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

                <div class="border-b border-gray-200 p-5">
                    <h3 class="text-lg font-semibold text-gray-900">
                        Purchase Items
                    </h3>

                    <p class="mt-1 text-sm text-gray-500">
                        Products and quantities included in this purchase order.
                    </p>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">

                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                    Product
                                </th>

                                <th class="whitespace-nowrap px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                    Quantity
                                </th>

                                <th class="whitespace-nowrap px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                    Unit Cost
                                </th>

                                <th class="whitespace-nowrap px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                    Subtotal
                                </th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-200 bg-white">

                            @forelse ($purchase->items as $item)
                                <tr wire:key="purchase-item-{{ $item->id }}">

                                    <td class="px-6 py-4">
                                        <div class="text-sm font-medium text-gray-900">
                                            {{ $item->product_name }}
                                        </div>

                                        <div class="mt-1 text-xs text-gray-500">
                                            SKU: {{ $item->sku }}
                                        </div>

                                        <div class="text-xs text-gray-500">
                                            Unit: {{ $item->unit_name }}
                                            ({{ $item->unit_abbreviation }})
                                        </div>
                                    </td>

                                    <td class="whitespace-nowrap px-6 py-4 text-right text-sm text-gray-700">
                                        {{ rtrim(rtrim(number_format((float) $item->quantity, 3, ',', ''), '0'), ',') }}
                                    </td>

                                    <td class="whitespace-nowrap px-6 py-4 text-right text-sm text-gray-700">
                                        Rp {{ number_format($item->unit_cost, 0, ',', '.') }}
                                    </td>

                                    <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium text-gray-900">
                                        Rp {{ number_format($item->subtotal, 0, ',', '.') }}
                                    </td>

                                </tr>

                            @empty
                                <tr>
                                    <td colspan="4" class="px-6 py-12 text-center">
                                        <p class="text-sm font-medium text-gray-900">
                                            No purchase items found.
                                        </p>

                                        <p class="mt-1 text-sm text-gray-500">
                                            This purchase order does not contain any items yet.
                                        </p>
                                    </td>
                                </tr>
                            @endforelse

                        </tbody>
                    </table>
                </div>

            </section>

        </div>

        {{-- Sidebar Summary --}}
        <div class="space-y-6">

            {{-- Purchase Summary --}}
            <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="mb-5">
                    <h3 class="text-lg font-semibold text-gray-900">
                        Purchase Summary
                    </h3>

                    <p class="mt-1 text-sm text-gray-500">
                        Financial summary of this purchase order.
                    </p>
                </div>

                <dl class="space-y-4">

                    <div class="flex justify-between gap-4 text-sm">
                        <dt class="text-gray-500">
                            Subtotal
                        </dt>

                        <dd class="font-medium text-gray-900">
                            Rp {{ number_format($purchase->subtotal, 0, ',', '.') }}
                        </dd>
                    </div>

                    <div class="flex justify-between gap-4 text-sm">
                        <dt class="text-gray-500">
                            Discount
                        </dt>

                        <dd class="font-medium text-gray-900">
                            Rp {{ number_format($purchase->discount_amount, 0, ',', '.') }}
                        </dd>
                    </div>

                    <div class="border-t border-gray-200 pt-4">
                        <div class="flex justify-between gap-4">
                            <dt class="text-sm font-semibold text-gray-900">
                                Total
                            </dt>

                            <dd class="text-lg font-bold text-indigo-600">
                                Rp {{ number_format($purchase->total_amount, 0, ',', '.') }}
                            </dd>
                        </div>
                    </div>

                </dl>

            </section>

            {{-- Goods Receiving Information --}}
            <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="mb-5">
                    <h3 class="text-lg font-semibold text-gray-900">
                        Goods Receiving
                    </h3>

                    <p class="mt-1 text-sm text-gray-500">
                        Receiving documents associated with this purchase order.
                    </p>
                </div>

                {{-- Receipt Summary --}}
                <div>
                    <p class="text-sm text-gray-500">
                        Total Receipts
                    </p>

                    <p class="mt-1 text-2xl font-bold text-gray-900">
                        {{ $purchase->goodsReceipts->count() }}
                    </p>

                    <p class="mt-1 text-xs text-gray-500">
                        Goods Receipt documents
                    </p>
                </div>

                {{-- Receipt List --}}
                <div class="mt-5 border-t border-gray-200 pt-4">

                    <h4 class="mb-3 text-sm font-semibold text-gray-900">
                        Receiving History
                    </h4>

                    @forelse ($purchase->goodsReceipts->sortByDesc('received_date') as $receipt)
                        <div
                            wire:key="goods-receipt-{{ $receipt->id }}"
                            class="border-b border-gray-100 py-3 last:border-b-0"
                        >

                            <div class="flex items-start justify-between gap-3">

                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900">
                                        {{ $receipt->receipt_number }}
                                    </p>

                                    <p class="mt-1 text-xs text-gray-500">
                                        Received:
                                        {{ $receipt->received_date->format('d M Y') }}
                                    </p>

                                    <p class="mt-1 text-xs text-gray-500">
                                        Received By:
                                        {{ $receipt->user->name }}
                                    </p>
                                </div>

                                <a
                                    href="{{ route('procurement.goods-receipts.show', $receipt->id) }}"
                                    wire:navigate
                                    class="shrink-0 text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                >
                                    View Details
                                </a>

                            </div>

                        </div>

                    @empty
                        <div class="rounded-lg bg-gray-50 px-4 py-6 text-center">
                            <p class="text-sm font-medium text-gray-900">
                                No goods receipts yet.
                            </p>

                            <p class="mt-1 text-xs text-gray-500">
                                No goods have been recorded as received for this purchase order.
                            </p>
                        </div>
                    @endforelse

                </div>

                {{-- Receiving Status Information --}}
                @if ($purchase->status === 'ordered')
                    <div class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-3">
                        <p class="text-xs leading-5 text-blue-800">
                            This purchase order is ready for goods receiving.
                        </p>
                    </div>
                @elseif ($purchase->status === 'partially_received')
                    <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3">
                        <p class="text-xs leading-5 text-amber-800">
                            This purchase order has been partially received.
                            Outstanding quantities may still be received.
                        </p>
                    </div>
                @elseif ($purchase->status === 'received')
                    <div class="mt-4 rounded-lg border border-green-200 bg-green-50 p-3">
                        <p class="text-xs leading-5 text-green-800">
                            All items in this purchase order have been received.
                        </p>
                    </div>
                @elseif ($purchase->status === 'cancelled')
                    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3">
                        <p class="text-xs leading-5 text-red-800">
                            This purchase order has been cancelled.
                            Goods receiving is no longer available.
                        </p>
                    </div>
                @endif

            </section>

        </div>

    </div>

    {{-- Confirmation Modal --}}
    <div
        x-cloak
        x-show="confirmationOpen"
        x-transition.opacity.duration.200ms
        class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="confirmation-modal-title"
        @click.self="closeConfirmation()"
    >
        {{-- Modal Overlay --}}
        <div
            class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm"
            @click="closeConfirmation()"
        ></div>

        {{-- Modal Content --}}
        <div
            x-show="confirmationOpen"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="translate-y-2 scale-95 opacity-0"
            x-transition:enter-end="translate-y-0 scale-100 opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="translate-y-0 scale-100 opacity-100"
            x-transition:leave-end="translate-y-2 scale-95 opacity-0"
            class="relative z-10 w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl"
            @click.stop
        >

            {{-- Ordered Icon --}}
            <div
                x-show="confirmationAction === 'ordered'"
                class="flex h-12 w-12 items-center justify-center rounded-full bg-indigo-100"
            >
                <svg
                    class="h-6 w-6 text-indigo-600"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M9 12l2 2 4-4m5-2.5A11.05 11.05 0 0112 3a11.05 11.05 0 01-8 4.5c-.5 2.5-.2 5.1.9 7.3A11 11 0 0012 21a11 11 0 007.1-6.2c1.1-2.2 1.4-4.8.9-7.3z"
                    />
                </svg>
            </div>

            {{-- Cancel Icon --}}
            <div
                x-show="confirmationAction === 'cancel'"
                class="flex h-12 w-12 items-center justify-center rounded-full bg-red-100"
            >
                <svg
                    class="h-6 w-6 text-red-600"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M6 18L18 6M6 6l12 12"
                    />
                </svg>
            </div>

            {{-- Modal Heading --}}
            <h3
                id="confirmation-modal-title"
                class="mt-5 text-lg font-semibold text-gray-900"
                x-text="confirmationAction === 'ordered'
                    ? 'Mark Purchase Order as Ordered?'
                    : 'Cancel Purchase Order?'"
            ></h3>

            {{-- Modal Description --}}
            <p
                class="mt-2 text-sm leading-6 text-gray-500"
                x-show="confirmationAction === 'ordered'"
            >
                This purchase order will be marked as ordered, indicating
                that it has been sent to the supplier. You can no longer
                edit its items after this action.
            </p>

            <p
                class="mt-2 text-sm leading-6 text-gray-500"
                x-show="confirmationAction === 'cancel'"
            >
                Are you sure you want to cancel this purchase order?
                This action cannot be undone. Purchase orders with
                recorded goods receipts cannot be cancelled.
            </p>

            {{-- Purchase Order Reference --}}
            <div class="mt-4 rounded-lg bg-gray-50 px-4 py-3">
                <p class="text-xs font-medium text-gray-500">
                    Purchase Order Number
                </p>

                <p class="mt-1 text-sm font-semibold text-gray-900">
                    {{ $purchase->purchase_number }}
                </p>
            </div>

            {{-- Modal Actions --}}
            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">

                <button
                    type="button"
                    @click="closeConfirmation()"
                    class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
                >
                    Keep Purchase Order
                </button>

                {{-- Confirm Ordered --}}
                <button
                    type="button"
                    x-show="confirmationAction === 'ordered'"
                    wire:click="markAsOrdered"
                    wire:loading.attr="disabled"
                    wire:target="markAsOrdered"
                    @click="closeConfirmation()"
                    class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="markAsOrdered">
                        Yes, Mark as Ordered
                    </span>

                    <span wire:loading wire:target="markAsOrdered">
                        Processing...
                    </span>
                </button>

                {{-- Confirm Cancellation --}}
                <button
                    type="button"
                    x-show="confirmationAction === 'cancel'"
                    wire:click="cancelPurchaseOrder"
                    wire:loading.attr="disabled"
                    wire:target="cancelPurchaseOrder"
                    @click="closeConfirmation()"
                    class="inline-flex items-center justify-center rounded-lg bg-red-600 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="cancelPurchaseOrder">
                        Yes, Cancel Purchase Order
                    </span>

                    <span wire:loading wire:target="cancelPurchaseOrder">
                        Processing...
                    </span>
                </button>

            </div>

        </div>
    </div>

</div>
