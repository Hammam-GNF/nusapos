<?php

use App\Models\GoodsReceipt;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component {
    public GoodsReceipt $goodsReceipt;

    public function mount(GoodsReceipt $goodsReceipt): void
    {
        Gate::authorize('manage-procurement');

        $this->loadGoodsReceipt($goodsReceipt->id);
    }

    private function loadGoodsReceipt(int $goodsReceiptId): void
    {
        $this->goodsReceipt = GoodsReceipt::query()
            ->whereHas('purchase', function ($query) {
                $query->where('store_id', auth()->user()->store_id);
            })
            ->with([
                'purchase.supplier',
                'purchase.user',
                'user',
                'items.purchaseItem',
            ])
            ->findOrFail($goodsReceiptId);
    }

    public function with(): array
    {
        return [
            'goodsReceipt' => $this->goodsReceipt,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <a
                href="{{ route('procurement.goods-receipts.index') }}"
                wire:navigate
                class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
            >
                &larr; Back to Goods Receipts
            </a>

            <h2 class="mt-2 text-2xl font-semibold text-gray-900">
                Goods Receipt Details
            </h2>

            <p class="mt-1 text-sm text-gray-600">
                {{ $goodsReceipt->receipt_number }}
            </p>
        </div>

        <span class="inline-flex w-fit items-center rounded-full bg-green-100 px-3 py-1 text-sm font-medium text-green-700">
            Recorded
        </span>

    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">

        {{-- Main Content --}}
        <div class="space-y-6 lg:col-span-2">

            {{-- Goods Receipt Information --}}
            <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="mb-5">
                    <h3 class="text-lg font-semibold text-gray-900">
                        Goods Receipt Information
                    </h3>

                    <p class="mt-1 text-sm text-gray-500">
                        General information about this goods receipt.
                    </p>
                </div>

                <dl class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                    <div>
                        <dt class="text-sm text-gray-500">
                            Receipt Number
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $goodsReceipt->receipt_number }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-sm text-gray-500">
                            Received Date
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $goodsReceipt->received_date->format('d M Y') }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-sm text-gray-500">
                            Purchase Order
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-indigo-600">
                            <a
                                href="{{ route('procurement.purchases.show', $goodsReceipt->purchase->id) }}"
                                wire:navigate
                                class="hover:text-indigo-800"
                            >
                                {{ $goodsReceipt->purchase->purchase_number }}
                            </a>
                        </dd>
                    </div>

                    <div>
                        <dt class="text-sm text-gray-500">
                            Supplier
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $goodsReceipt->purchase->supplier->name }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-sm text-gray-500">
                            Received By
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $goodsReceipt->user->name }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-sm text-gray-500">
                            PO Created By
                        </dt>

                        <dd class="mt-1 text-sm font-medium text-gray-900">
                            {{ $goodsReceipt->purchase->user->name }}
                        </dd>
                    </div>

                </dl>

                @if ($goodsReceipt->notes)
                    <div class="mt-5 border-t border-gray-200 pt-4">
                        <dt class="text-sm text-gray-500">
                            Notes
                        </dt>

                        <dd class="mt-1 whitespace-pre-line text-sm text-gray-900">
                            {{ $goodsReceipt->notes }}
                        </dd>
                    </div>
                @endif

            </section>

            {{-- Received Items --}}
            <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

                <div class="border-b border-gray-200 p-5">
                    <h3 class="text-lg font-semibold text-gray-900">
                        Received Items
                    </h3>

                    <p class="mt-1 text-sm text-gray-500">
                        Products and quantities recorded in this goods receipt.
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
                                    Actual Unit Cost
                                </th>

                                <th class="whitespace-nowrap px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                                    Subtotal
                                </th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-200 bg-white">

                            @forelse ($goodsReceipt->items as $item)
                                <tr wire:key="goods-receipt-item-{{ $item->id }}">

                                    <td class="px-6 py-4">
                                        <div class="text-sm font-medium text-gray-900">
                                            {{ $item->purchaseItem->product_name }}
                                        </div>

                                        <div class="mt-1 text-xs text-gray-500">
                                            SKU: {{ $item->purchaseItem->sku }}
                                        </div>

                                        <div class="text-xs text-gray-500">
                                            Unit: {{ $item->purchaseItem->unit_name }}
                                            ({{ $item->purchaseItem->unit_abbreviation }})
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
                                            No received items found.
                                        </p>

                                        <p class="mt-1 text-sm text-gray-500">
                                            This goods receipt does not contain any items.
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

            {{-- Receipt Summary --}}
            <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="mb-5">
                    <h3 class="text-lg font-semibold text-gray-900">
                        Receipt Summary
                    </h3>

                    <p class="mt-1 text-sm text-gray-500">
                        Financial summary of this goods receipt.
                    </p>
                </div>

                <dl class="space-y-4">

                    <div class="flex justify-between gap-4 text-sm">
                        <dt class="text-gray-500">
                            Total Items
                        </dt>

                        <dd class="font-medium text-gray-900">
                            {{ $goodsReceipt->items->count() }}
                        </dd>
                    </div>

                    <div class="flex justify-between gap-4 text-sm">
                        <dt class="text-gray-500">
                            Total Quantity
                        </dt>

                        <dd class="font-medium text-gray-900">
                            {{ rtrim(rtrim(number_format((float) $goodsReceipt->items->sum('quantity'), 3, ',', ''), '0'), ',') }}
                        </dd>
                    </div>

                    <div class="border-t border-gray-200 pt-4">
                        <div class="flex justify-between gap-4">
                            <dt class="text-sm font-semibold text-gray-900">
                                Total Received Value
                            </dt>

                            <dd class="text-lg font-bold text-indigo-600">
                                Rp {{ number_format($goodsReceipt->items->sum('subtotal'), 0, ',', '.') }}
                            </dd>
                        </div>
                    </div>

                </dl>

            </section>

            {{-- Purchase Order Reference --}}
            <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="mb-5">
                    <h3 class="text-lg font-semibold text-gray-900">
                        Purchase Order
                    </h3>

                    <p class="mt-1 text-sm text-gray-500">
                        Reference information for this receipt.
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">
                        Purchase Order Number
                    </p>

                    <a
                        href="{{ route('procurement.purchases.show', $goodsReceipt->purchase->id) }}"
                        wire:navigate
                        class="mt-1 inline-block text-sm font-semibold text-indigo-600 hover:text-indigo-800"
                    >
                        {{ $goodsReceipt->purchase->purchase_number }}
                    </a>
                </div>

                <div class="mt-4">
                    <p class="text-sm text-gray-500">
                        Purchase Order Total
                    </p>

                    <p class="mt-1 text-lg font-bold text-gray-900">
                        Rp {{ number_format($goodsReceipt->purchase->total_amount, 0, ',', '.') }}
                    </p>
                </div>

            </section>

            {{-- Record Information --}}
            <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="mb-4">
                    <h3 class="text-lg font-semibold text-gray-900">
                        Record Information
                    </h3>

                    <p class="mt-1 text-sm text-gray-500">
                        Document record status.
                    </p>
                </div>

                <div class="rounded-lg border border-blue-200 bg-blue-50 p-4">
                    <p class="text-sm font-medium text-blue-800">
                        Immutable Document
                    </p>

                    <p class="mt-1 text-xs leading-5 text-blue-700">
                        This goods receipt is a historical record.
                        It cannot be edited or deleted through normal operations.
                    </p>
                </div>

            </section>

        </div>

    </div>
</div>
