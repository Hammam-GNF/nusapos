<?php

use App\Models\Product;
use App\Models\Sale;
use App\Services\Sales\SaleCartService;
use App\Services\Sales\SaleCheckoutService;
use App\Support\NumberFormatter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public ?int $saleId = null;

    #[Url]
    public string $search = '';

    public string $discountAmount = '0';

    public string $receivedAmount = '';

    public array $quantityInputs = [];

    /**
     * Initialize the active draft for the authenticated cashier.
     */
    public function mount(SaleCartService $cartService): void
    {
        Gate::authorize('access-pos');

        $sale = $cartService->getOrCreateDraft(auth()->user());

        $this->saleId = $sale->id;
        $this->discountAmount = (string) $sale->discount_amount;

        $this->syncQuantityInputs($sale);
    }

    /**
     * Get the current sale and verify its ownership.
     */
    private function currentSale(): Sale
    {
        Gate::authorize('access-pos');

        return Sale::query()
            ->whereKey($this->saleId)
            ->where('store_id', auth()->user()->store_id)
            ->where('user_id', auth()->id())
            ->with([
                'items.product.unit',
                'payments.paymentMethod',
            ])
            ->firstOrFail();
    }

    /**
     * Synchronize quantity input values with persisted sale items.
     */
    private function syncQuantityInputs(Sale $sale): void
    {
        $this->quantityInputs = [];

        foreach ($sale->items as $item) {
            $this->quantityInputs[$item->id] = NumberFormatter::quantity(
                $item->quantity
            );
        }
    }

    /**
     * Build the active product query for the current store.
     */
    private function productQuery(): Builder
    {
        $storeId = auth()->user()->store_id;

        return Product::query()
            ->leftJoin('inventory_stocks', function ($join) use ($storeId) {
                $join->on('inventory_stocks.product_id', '=', 'products.id')
                    ->where('inventory_stocks.store_id', '=', $storeId);
            })
            ->select('products.*')
            ->selectRaw(
                'COALESCE(inventory_stocks.quantity, 0) AS stock_quantity'
            )
            ->with('unit')
            ->where('products.is_active', true)
            ->when(
                trim($this->search) !== '',
                function ($query) {
                    $search = trim($this->search);

                    $query->where(function ($query) use ($search) {
                        $query->where(
                            'products.name',
                            'like',
                            '%'.$search.'%'
                        )
                            ->orWhere(
                                'products.sku',
                                'like',
                                '%'.$search.'%'
                            )
                            ->orWhere(
                                'products.barcode',
                                'like',
                                '%'.$search.'%'
                            );
                    });
                }
            )
            ->orderBy('products.name');
    }

    /**
     * Add a product to the active cart.
     */
    public function addProduct(
        int $productId,
        SaleCartService $cartService
    ): void {
        $sale = $this->currentSale();

        if ($sale->status !== Sale::STATUS_DRAFT) {
            $this->addError('sale', 'Transaksi ini sudah selesai.');

            return;
        }

        $cartService->addItem(
            auth()->user(),
            $productId
        );

        $sale = $this->currentSale();

        $this->syncQuantityInputs($sale);
        $this->discountAmount = (string) $sale->discount_amount;

        $this->resetValidation();
    }

    /**
     * Update the quantity of an existing cart item.
     */
    public function updateQuantity(
        int $itemId,
        SaleCartService $cartService
    ): void {
        $sale = $this->currentSale();

        if ($sale->status !== Sale::STATUS_DRAFT) {
            $this->addError('sale', 'Transaksi ini sudah selesai.');

            return;
        }

        $quantity = $this->quantityInputs[$itemId] ?? '';

        $cartService->updateItem(
            auth()->user(),
            $itemId,
            (string) $quantity
        );

        $sale = $this->currentSale();

        $this->syncQuantityInputs($sale);

        $this->resetValidation();
    }

    /**
     * Remove an item from the active cart.
     */
    public function removeProduct(
        int $itemId,
        SaleCartService $cartService
    ): void {
        $sale = $this->currentSale();

        if ($sale->status !== Sale::STATUS_DRAFT) {
            $this->addError('sale', 'Transaksi ini sudah selesai.');

            return;
        }

        $cartService->removeItem(
            auth()->user(),
            $itemId
        );

        $sale = $this->currentSale();

        $this->syncQuantityInputs($sale);
        $this->resetValidation();
    }

    /**
     * Apply a nominal transaction discount.
     */
    public function applyDiscount(
        SaleCartService $cartService
    ): void {
        $sale = $this->currentSale();

        if ($sale->status !== Sale::STATUS_DRAFT) {
            $this->addError('sale', 'Transaksi ini sudah selesai.');

            return;
        }

        $discount = trim($this->discountAmount);

        if (! preg_match('/^\d{1,14}$/D', $discount)) {
            $this->addError(
                'discountAmount',
                'Diskon harus berupa angka Rupiah tanpa desimal.'
            );

            return;
        }

        $cartService->updateDiscount(
            auth()->user(),
            $sale->id,
            (int) $discount
        );

        $sale = $this->currentSale();

        $this->discountAmount = (string) $sale->discount_amount;

        $this->resetValidation();
    }

    /**
     * Complete checkout using cash payment.
     */
    public function checkout(
        SaleCheckoutService $checkoutService
    ): void {
        $sale = $this->currentSale();

        if ($sale->status !== Sale::STATUS_DRAFT) {
            $this->addError('sale', 'Transaksi ini sudah selesai.');

            return;
        }

        $received = trim($this->receivedAmount);

        if (! preg_match('/^\d{1,14}$/D', $received)) {
            $this->addError(
                'receivedAmount',
                'Masukkan nominal uang yang diterima dalam Rupiah.'
            );

            return;
        }

        $completedSale = $checkoutService->checkout(
            auth()->user(),
            $sale->id,
            (int) $received
        );

        $this->saleId = $completedSale->id;
        $this->receivedAmount = '';

        $this->dispatch(
            'sale-completed',
            invoice: $completedSale->invoice_number
        );

        $this->resetValidation();
    }

    /**
     * Start a new transaction after completing the previous sale.
     */
    public function newTransaction(
        SaleCartService $cartService
    ): void {
        $sale = $cartService->getOrCreateDraft(auth()->user());

        $this->saleId = $sale->id;
        $this->discountAmount = (string) $sale->discount_amount;
        $this->receivedAmount = '';

        $this->syncQuantityInputs($sale);
        $this->resetValidation();
    }

    /**
     * Render the POS page.
     */
    public function with(): array
    {
        $sale = $this->currentSale();

        return [
            'sale' => $sale,
            'products' => $this->productQuery()->paginate(12),
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Point of Sale
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Select products, manage the cart, and process cash transactions.
        </p>
    </div>

    {{-- Transaction Information --}}
    <div class="flex flex-col gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-xs font-medium uppercase tracking-wider text-gray-500">
                Invoice Number
            </p>

            <p class="mt-1 font-semibold text-gray-900">
                {{ $sale->invoice_number }}
            </p>
        </div>

        <div class="flex items-center gap-2">
            @if ($sale->status === Sale::STATUS_DRAFT)
                <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-700">
                    Draft
                </span>
            @else
                <span class="inline-flex rounded-full bg-green-100 px-3 py-1 text-xs font-medium text-green-700">
                    Completed
                </span>
            @endif
        </div>
    </div>

    {{-- Validation Errors --}}
    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 p-4">
            <p class="text-sm font-medium text-red-800">
                Ada masalah saat memproses transaksi.
            </p>

            <ul class="mt-2 list-inside list-disc space-y-1 text-sm text-red-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($sale->status === Sale::STATUS_COMPLETED)
        {{-- Completed Transaction --}}
        <div class="rounded-xl border border-green-200 bg-green-50 p-6">
            <div class="flex items-start gap-3">
                <div class="rounded-full bg-green-100 p-2 text-green-700">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="m5 12 4 4L19 6"
                        />
                    </svg>
                </div>

                <div class="flex-1">
                    <h3 class="text-lg font-semibold text-green-900">
                        Transaction Completed
                    </h3>

                    <p class="mt-1 text-sm text-green-800">
                        Invoice {{ $sale->invoice_number }} berhasil dibayar.
                    </p>

                    @if ($sale->payments->isNotEmpty())
                        <div class="mt-4 space-y-1 text-sm text-green-900">
                            <p>
                                Total:
                                <strong>
                                    Rp {{ number_format((int) $sale->total_amount, 0, ',', '.') }}
                                </strong>
                            </p>

                            <p>
                                Received:
                                Rp {{ number_format((int) $sale->payments->first()->received_amount, 0, ',', '.') }}
                            </p>

                            <p>
                                Change:
                                <strong>
                                    Rp {{ number_format((int) $sale->payments->first()->change_amount, 0, ',', '.') }}
                                </strong>
                            </p>
                        </div>
                    @endif

                    <button
                        type="button"
                        wire:click="newTransaction"
                        wire:loading.attr="disabled"
                        class="mt-5 inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span wire:loading.remove wire:target="newTransaction">
                            New Transaction
                        </span>

                        <span wire:loading wire:target="newTransaction">
                            Creating...
                        </span>
                    </button>
                </div>
            </div>
        </div>
    @else
        {{-- POS Workspace --}}
        <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">

            {{-- Product Selection --}}
            <section class="space-y-4 xl:col-span-2">

                <div class="rounded-xl border border-gray-200 bg-white shadow-sm">

                    <div class="space-y-4 border-b border-gray-200 p-5">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">
                                Select Products
                            </h3>

                            <p class="mt-1 text-sm text-gray-500">
                                Search by product name, SKU, or barcode.
                            </p>
                        </div>

                        <input
                            wire:model.live.debounce.300ms="search"
                            type="search"
                            placeholder="Search name, SKU, barcode..."
                            class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                    </div>

                    <div class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3">

                        @forelse ($products as $product)
                            @php
                                $availableStock = (float) $product->stock_quantity;
                                $isAvailable = $availableStock > 0;
                            @endphp

                            <div
                                wire:key="pos-product-{{ $product->id }}"
                                class="flex flex-col justify-between rounded-lg border border-gray-200 p-4 transition {{ $isAvailable ? 'hover:border-indigo-300 hover:shadow-sm' : 'bg-gray-50' }}"
                            >
                                <div>
                                    <h4 class="line-clamp-2 text-sm font-semibold text-gray-900">
                                        {{ $product->name }}
                                    </h4>

                                    <p class="mt-1 text-xs text-gray-500">
                                        SKU: {{ $product->sku }}
                                    </p>

                                    <p class="mt-3 text-base font-semibold text-indigo-600">
                                        Rp {{ number_format((int) $product->selling_price, 0, ',', '.') }}
                                    </p>

                                    <div class="mt-2">
                                        @if ($isAvailable)
                                            <span class="text-xs text-green-700">
                                                Stock:
                                                {{ NumberFormatter::quantity($product->stock_quantity) }}
                                                {{ $product->unit?->name ?? '' }}
                                            </span>
                                        @else
                                            <span class="text-xs font-medium text-red-600">
                                                Out of Stock
                                            </span>
                                        @endif
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    wire:click="addProduct({{ $product->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="addProduct({{ $product->id }})"
                                    @disabled(! $isAvailable)
                                    class="mt-4 w-full rounded-lg px-3 py-2 text-sm font-medium transition disabled:cursor-not-allowed disabled:opacity-50 {{ $isAvailable ? 'bg-indigo-600 text-white hover:bg-indigo-700' : 'bg-gray-200 text-gray-500' }}"
                                >
                                    <span wire:loading.remove wire:target="addProduct({{ $product->id }})">
                                        Add to Cart
                                    </span>

                                    <span wire:loading wire:target="addProduct({{ $product->id }})">
                                        Adding...
                                    </span>
                                </button>
                            </div>

                        @empty
                            <div class="col-span-full py-10 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No products found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    Try another search keyword.
                                </p>
                            </div>
                        @endforelse

                    </div>

                    {{-- Product Pagination --}}
                    @if ($products->hasPages())
                        <div class="border-t border-gray-200 px-5 py-4">
                            {{ $products->links() }}
                        </div>
                    @endif

                </div>
            </section>

            {{-- Shopping Cart --}}
            <section class="space-y-4 xl:sticky xl:top-24">

                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

                    <div class="border-b border-gray-200 p-5">
                        <div class="flex items-center justify-between">
                            <h3 class="text-lg font-semibold text-gray-900">
                                Current Cart
                            </h3>

                            <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-medium text-indigo-700">
                                {{ $sale->items->count() }} Items
                            </span>
                        </div>
                    </div>

                    {{-- Cart Items --}}
                    <div class="max-h-[420px] divide-y divide-gray-100 overflow-y-auto">

                        @forelse ($sale->items as $item)
                            <div
                                wire:key="pos-cart-item-{{ $item->id }}"
                                class="space-y-3 p-4"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <h4 class="text-sm font-semibold text-gray-900">
                                            {{ $item->product_name }}
                                        </h4>

                                        <p class="mt-1 text-xs text-gray-500">
                                            Rp {{ number_format((int) $item->unit_price, 0, ',', '.') }}
                                            / unit
                                        </p>
                                    </div>

                                    <button
                                        type="button"
                                        wire:click="removeProduct({{ $item->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="removeProduct({{ $item->id }})"
                                        class="shrink-0 text-xs font-medium text-red-600 hover:text-red-800"
                                    >
                                        Remove
                                    </button>
                                </div>

                                <div class="flex items-end justify-between gap-3">
                                    <div class="flex items-end gap-2">
                                        <div>
                                            <label class="mb-1 block text-xs text-gray-500">
                                                Quantity
                                            </label>

                                            <input
                                                wire:model="quantityInputs.{{ $item->id }}"
                                                type="text"
                                                inputmode="decimal"
                                                class="w-24 rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                            >
                                        </div>

                                        <button
                                            type="button"
                                            wire:click="updateQuantity({{ $item->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="updateQuantity({{ $item->id }})"
                                            class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50"
                                        >
                                            Update
                                        </button>
                                    </div>

                                    <div class="text-right">
                                        <p class="text-xs text-gray-500">
                                            Subtotal
                                        </p>

                                        <p class="text-sm font-semibold text-gray-900">
                                            Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                        @empty
                            <div class="px-5 py-12 text-center">
                                <svg class="mx-auto h-10 w-10 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="1.5"
                                        d="M3 3h2l2.2 11.1a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 2-1.6L20 7H6"
                                    />
                                    <circle cx="10" cy="20" r="1" />
                                    <circle cx="17" cy="20" r="1" />
                                </svg>

                                <p class="mt-3 text-sm font-medium text-gray-900">
                                    Your cart is empty.
                                </p>

                                <p class="mt-1 text-xs text-gray-500">
                                    Select products to start a transaction.
                                </p>
                            </div>
                        @endforelse

                    </div>

                    {{-- Cart Summary --}}
                    <div class="space-y-4 border-t border-gray-200 bg-gray-50 p-5">

                        <div class="space-y-2 text-sm">
                            <div class="flex items-center justify-between text-gray-600">
                                <span>Subtotal</span>

                                <span>
                                    Rp {{ number_format((int) $sale->subtotal, 0, ',', '.') }}
                                </span>
                            </div>

                            <div class="space-y-2">
                                <label for="pos-discount" class="block text-sm text-gray-600">
                                    Transaction Discount (Rp)
                                </label>

                                <div class="flex gap-2">
                                    <input
                                        wire:model="discountAmount"
                                        id="pos-discount"
                                        type="number"
                                        min="0"
                                        step="1"
                                        inputmode="numeric"
                                        class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                    >

                                    <button
                                        type="button"
                                        wire:click="applyDiscount"
                                        wire:loading.attr="disabled"
                                        wire:target="applyDiscount"
                                        class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-100"
                                    >
                                        Apply
                                    </button>
                                </div>
                            </div>

                            <div class="flex items-center justify-between text-gray-600">
                                <span>Tax</span>

                                <span>
                                    Rp {{ number_format((int) $sale->tax_amount, 0, ',', '.') }}
                                </span>
                            </div>
                        </div>

                        <div class="border-t border-gray-200 pt-3">
                            <div class="flex items-center justify-between">
                                <span class="text-base font-semibold text-gray-900">
                                    Total
                                </span>

                                <span class="text-xl font-bold text-indigo-600">
                                    Rp {{ number_format((int) $sale->total_amount, 0, ',', '.') }}
                                </span>
                            </div>
                        </div>

                        {{-- Cash Payment --}}
                        <div class="space-y-3 border-t border-gray-200 pt-4">
                            <div>
                                <label for="pos-received-amount" class="mb-1 block text-sm font-medium text-gray-700">
                                    Cash Received (Rp)
                                </label>

                                <input
                                    wire:model="receivedAmount"
                                    id="pos-received-amount"
                                    type="number"
                                    min="0"
                                    step="1"
                                    inputmode="numeric"
                                    placeholder="Enter received amount"
                                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                            </div>

                            <button
                                type="button"
                                wire:click="checkout"
                                wire:loading.attr="disabled"
                                wire:target="checkout"
                                @disabled($sale->items->isEmpty())
                                class="flex w-full items-center justify-center rounded-lg bg-green-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-green-700 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <span wire:loading.remove wire:target="checkout">
                                    Complete Cash Payment
                                </span>

                                <span wire:loading wire:target="checkout">
                                    Processing Payment...
                                </span>
                            </button>

                            <p class="text-center text-xs text-gray-500">
                                Stock will be deducted after successful checkout.
                            </p>
                        </div>

                    </div>
                </div>
            </section>

        </div>
    @endif

</div>
