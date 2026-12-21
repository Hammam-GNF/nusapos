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
                'goodsReceipts',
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

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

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
                        wire:click="markAsOrdered"
                        wire:confirm="Are you sure you want to mark this purchase order as ordered?"
                        wire:loading.attr="disabled"
                        wire:target="markAsOrdered"
                        class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="markAsOrdered">
                            Mark as Ordered
                        </span>

                        <span wire:loading wire:target="markAsOrdered">
                            Processing...
                        </span>
                    </button>
                @endif

                <button
                    type="button"
                    wire:click="cancelPurchaseOrder"
                    wire:confirm="Are you sure you want to cancel this purchase order? This action cannot be undone."
                    wire:loading.attr="disabled"
                    wire:target="cancelPurchaseOrder"
                    class="inline-flex items-center justify-center rounded-lg border border-red-300 bg-white px-4 py-2.5 text-sm font-medium text-red-700 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="cancelPurchaseOrder">
                        Cancel Purchase Order
                    </span>

                    <span wire:loading wire:target="cancelPurchaseOrder">
                        Processing...
                    </span>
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
                                        {{ number_format((float) $item->quantity, 3, ',', '.') }}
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

                <div class="mt-5 border-t border-gray-200 pt-4">
                    <p class="text-xs leading-5 text-gray-500">
                        Detailed receiving information will be available
                        after the Goods Receiving feature is implemented.
                    </p>
                </div>

            </section>

        </div>

    </div>
</div>
