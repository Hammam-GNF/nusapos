<?php

use App\Services\Dashboard\DashboardService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Computed]
    public function dashboard(): array
    {
        return app(DashboardService::class)
            ->generate(auth()->user());
    }

    #[Computed]
    public function isCashier(): bool
    {
        return auth()->user()->hasRole('cashier');
    }

    public function rupiah(int|float|string $amount): string
    {
        return 'Rp'.number_format((float) $amount, 0, ',', '.');
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    {{-- Page header --}}
    <div>
        <h1 class="text-2xl font-semibold text-gray-900">
            Dashboard
        </h1>

        @if ($this->dashboard['store'])
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <p class="text-sm font-medium text-gray-700">
                    {{ $this->dashboard['store']['name'] }}
                </p>

                <span class="text-gray-400" aria-hidden="true">
                    &bull;
                </span>

                <span class="text-sm text-gray-500">
                    {{ $this->dashboard['store']['code'] }}
                </span>
            </div>
        @endif

        <p class="mt-1 text-sm text-gray-600">
            Welcome, {{ auth()->user()->name }}.
        </p>
    </div>

    @if (! $this->dashboard['has_active_store'])
        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-gray-900">
                Store Unavailable
            </h2>

            <p class="mt-2 text-sm text-gray-600">
                Dashboard data is unavailable because the store is inactive
                or is not assigned to this account.
            </p>
        </div>
    @else
        {{-- Owner and Admin --}}
        @if (! $this->isCashier && $this->dashboard['sales'] !== null)
            <section class="space-y-3">
                <h2 class="text-lg font-semibold text-gray-900">
                    Store Overview
                </h2>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-600">
                            Today's Net Sales
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-900">
                            {{ $this->rupiah($this->dashboard['sales']['net_sales']) }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-600">
                            Today's Transactions
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-900">
                            {{ $this->dashboard['sales']['total_transactions'] }}
                        </p>
                    </div>

                    @if ($this->dashboard['expenses'] !== null)
                        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <p class="text-sm text-gray-600">
                                Today's Expenses
                            </p>

                            <p class="mt-2 text-2xl font-semibold text-gray-900">
                                {{ $this->rupiah($this->dashboard['expenses']['total_expenses']) }}
                            </p>
                        </div>
                    @endif

                    @if ($this->dashboard['inventory'] !== null)
                        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <p class="text-sm text-gray-600">
                                Inventory Value
                            </p>

                            <p class="mt-2 text-2xl font-semibold text-gray-900">
                                {{ $this->rupiah($this->dashboard['inventory']->total_inventory_value) }}
                            </p>
                        </div>
                    @endif
                </div>
            </section>

            @if ($this->dashboard['inventory'] !== null)
                <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-semibold text-gray-900">
                        Stock Overview
                    </h2>

                    <p class="mt-1 text-sm text-gray-600">
                        Stock status for active products with a low-stock threshold of 5.
                    </p>

                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="rounded-lg bg-gray-50 p-4">
                            <p class="text-sm text-gray-600">
                                Healthy Stock
                            </p>

                            <p class="mt-1 text-xl font-semibold text-gray-900">
                                {{ $this->dashboard['inventory']->healthy_stock_products }}
                            </p>
                        </div>

                        <div class="rounded-lg bg-gray-50 p-4">
                            <p class="text-sm text-gray-600">
                                Low Stock
                            </p>

                            <p class="mt-1 text-xl font-semibold text-amber-600">
                                {{ $this->dashboard['inventory']->low_stock_products }}
                            </p>
                        </div>

                        <div class="rounded-lg bg-gray-50 p-4">
                            <p class="text-sm text-gray-600">
                                Out of Stock
                            </p>

                            <p class="mt-1 text-xl font-semibold text-red-600">
                                {{ $this->dashboard['inventory']->out_of_stock_products }}
                            </p>
                        </div>
                    </div>
                </section>
            @endif
        @endif

        {{-- Cashier --}}
        @if ($this->isCashier)
            <section class="space-y-3">
                <h2 class="text-lg font-semibold text-gray-900">
                    Cashier Overview
                </h2>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-600">
                            My Sales Today
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-900">
                            {{ $this->rupiah($this->dashboard['sales']['net_sales'] ?? 0) }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-600">
                            My Transactions Today
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-900">
                            {{ $this->dashboard['sales']['total_transactions'] ?? 0 }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-600">
                            Shift Status
                        </p>

                        @if ($this->dashboard['active_shift'])
                            <p class="mt-2 text-lg font-semibold text-green-600">
                                Shift Open
                            </p>

                            <p class="mt-1 text-sm text-gray-500">
                                Opened:
                                {{ \Illuminate\Support\Carbon::parse($this->dashboard['active_shift']->opened_at)->format('d/m/Y H:i') }}
                            </p>
                        @else
                            <p class="mt-2 text-lg font-semibold text-gray-700">
                                No Active Shift
                            </p>
                        @endif
                    </div>
                </div>
            </section>
        @endif

        {{-- Quick access --}}
        <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold text-gray-900">
                Quick Access
            </h2>

            <div class="mt-4 flex flex-wrap gap-3">
                @can('access-pos')
                    <a
                        href="{{ route('pos.index') }}"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                    >
                        Open POS
                    </a>

                    <a
                        href="{{ route('pos.sales.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Sales History
                    </a>
                @endcan

                @can('view-reports')
                    <a
                        href="{{ route('reports.sales.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Sales Report
                    </a>

                    <a
                        href="{{ route('reports.profit.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Profit Report
                    </a>
                @endcan

                @can('view-inventory')
                    <a
                        href="{{ route('inventory.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Inventory
                    </a>
                @endcan

                @can('manage-expenses')
                    <a
                        href="{{ route('expenses.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Expenses
                    </a>
                @endcan
            </div>
        </section>
    @endif
</div>
