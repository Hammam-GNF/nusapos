<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component
{
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<aside class="flex h-full flex-col bg-gray-900 text-white">
    {{-- Brand --}}
    <div class="flex h-16 shrink-0 items-center border-b border-gray-800 px-6">
        <a
            href="{{ route('dashboard') }}"
            wire:navigate
            @click="$dispatch('close-sidebar')"
            class="flex items-center gap-3"
        >
            <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-600 font-bold text-white">
                N
            </div>

            <span class="text-lg font-semibold tracking-wide">
                NusaPOS
            </span>
        </a>
    </div>

    {{-- Navigation --}}
    <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-6">
        {{-- Main Menu --}}
        <div>
            <p class="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-gray-500">
                Main Menu
            </p>

            <a
                href="{{ route('dashboard') }}"
                wire:navigate
                @click="$dispatch('close-sidebar')"
                @class([
                    'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                    'bg-indigo-600 text-white' => request()->routeIs('dashboard'),
                    'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('dashboard'),
                ])
            >
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="1.8"
                        d="M3 10.5 12 3l9 7.5M5.25 9v11.25h13.5V9M9 20.25v-6h6v6"
                    />
                </svg>

                <span>Dashboard</span>
            </a>
        </div>

        {{-- Catalog --}}
        @can('manage-catalog')
            <div>
                <p class="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Catalog
                </p>

                <a
                    href="{{ route('catalog.categories.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('catalog.categories.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('catalog.categories.*'),
                    ])
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M4 5.25h16M4 12h16M4 18.75h16"
                        />
                    </svg>

                    <span>Categories</span>
                </a>

                <a
                    href="{{ route('catalog.brands.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('catalog.brands.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('catalog.brands.*'),
                    ])
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M7 7h10l2 5-7 7-7-7 2-5ZM7 7l5 5 5-5"
                        />
                    </svg>

                    <span>Brands</span>
                </a>

                <a
                    href="{{ route('catalog.units.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('catalog.units.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('catalog.units.*'),
                    ])
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9ZM12 12l8-4.5M12 12v9m0-9L4 7.5"
                        />
                    </svg>

                    <span>Units</span>
                </a>

                <a
                    href="{{ route('catalog.products.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('catalog.products.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('catalog.products.*'),
                    ])
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9ZM8 9.75h8M8 13.5h8"
                        />
                    </svg>

                    <span>Products</span>
                </a>
            </div>
        @endcan

        {{-- Procurement Menu --}}
        @can('manage-procurement')
            <div>
                <p class="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Procurement
                </p>

                <div class="space-y-1">
                    <a
                        href="{{ route('procurement.suppliers.index') }}"
                        wire:navigate
                        @click="$dispatch('close-sidebar')"
                        @class([
                            'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                            'bg-indigo-600 text-white' => request()->routeIs('procurement.suppliers.*'),
                            'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('procurement.suppliers.*'),
                        ])
                    >
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M16 18.5a4 4 0 0 0-8 0M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM19 8v6m-3-3h6"
                            />
                        </svg>

                        <span>Suppliers</span>
                    </a>

                    <a
                        href="{{ route('procurement.purchases.index') }}"
                        wire:navigate
                        @click="$dispatch('close-sidebar')"
                        @class([
                            'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                            'bg-indigo-600 text-white' => request()->routeIs('procurement.purchases.*'),
                            'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('procurement.purchases.*'),
                        ])
                    >
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M3.75 7.5h16.5v12h-16.5v-12ZM3.75 10.5h16.5M8.25 7.5V4.5h7.5v3M8.25 14.25h3.75"
                            />
                        </svg>

                        <span>Purchase Orders</span>
                    </a>

                    <a
                        href="{{ route('procurement.goods-receipts.index') }}"
                        wire:navigate
                        @click="$dispatch('close-sidebar')"
                        @class([
                            'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                            'bg-indigo-600 text-white' => request()->routeIs('procurement.goods-receipts.*'),
                            'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('procurement.goods-receipts.*'),
                        ])
                    >
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M4 4.5h16v15H4v-15ZM8 8h8M8 12h8M8 16h4"
                            />
                        </svg>

                        <span>Goods Receipts</span>
                    </a>
                </div>
            </div>
        @endcan

        {{-- Inventory --}}
        @can('view-inventory')
            <div>
                <p class="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Inventory
                </p>

                <a
                    href="{{ route('inventory.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('inventory.index', 'inventory.show'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('inventory.index', 'inventory.show'),
                    ])
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M20.25 7.5l-8.25-4.5-8.25 4.5m16.5 0L12 12m8.25-4.5v9L12 21m0-9L3.75 7.5M12 12v9m-8.25-13.5v9L12 21"
                        />
                    </svg>

                    <span>Stock Overview</span>
                </a>

                <a
                    href="{{ route('inventory.movements.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('inventory.movements.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('inventory.movements.*'),
                    ])
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M3 12h4l3-8 4 16 3-8h4"
                        />
                    </svg>

                    <span>Stock Movement History</span>
                </a>

                @can('manage-inventory')
                    <a
                        href="{{ route('inventory.adjustments.create') }}"
                        wire:navigate
                        @click="$dispatch('close-sidebar')"
                        @class([
                            'mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                            'bg-indigo-600 text-white' => request()->routeIs('inventory.adjustments.*'),
                            'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('inventory.adjustments.*'),
                        ])
                    >
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M12 5v14m-7-7h14"
                            />
                        </svg>

                        <span>Stock Adjustment</span>
                    </a>
                @endcan
            </div>
        @endcan

        {{-- Customers --}}
        @can('manage-customers')
            <div>
                <p class="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Customer Management
                </p>

                <a
                    href="{{ route('customers.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('customers.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('customers.*'),
                    ])
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M16 18.5a4 4 0 0 0-8 0M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM19 8v6m-3-3h6"
                        />
                    </svg>

                    <span>Customers</span>
                </a>
            </div>
        @endcan

        {{-- Payment Methods --}}
        @can('manage-payment-methods')
            <div>
                <p class="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Payment Management
                </p>

                <a
                    href="{{ route('payment-methods.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('payment-methods.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('payment-methods.*'),
                    ])
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M3.75 7.5h16.5m-15 0v10.125A1.875 1.875 0 0 0 7.125 19.5h9.75a1.875 1.875 0 0 0 1.875-1.875V7.5M7.5 7.5V5.625A1.875 1.875 0 0 1 9.375 3.75h5.25A1.875 1.875 0 0 1 16.5 5.625V7.5"
                        />
                    </svg>

                    <span>Payment Methods</span>
                </a>
            </div>
        @endcan

        {{-- Expense Management --}}
        @can('manage-expenses')
            <div>
                <p class="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Expense Management
                </p>

                {{-- Expenses --}}
                <a
                    href="{{ route('expenses.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('expenses.index'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('expenses.index'),
                    ])
                >
                    <svg
                        class="h-5 w-5 shrink-0"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M6 3h12v18l-3-2-3 2-3-2-3 2V3ZM9 7h6M9 11h6M9 15h3"
                        />
                    </svg>

                    <span>Expenses</span>
                </a>

                {{-- Expense Categories --}}
                <a
                    href="{{ route('expenses.categories.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('expenses.categories.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('expenses.categories.*'),
                    ])
                >
                    <svg
                        class="h-5 w-5 shrink-0"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M4 5.25h16v13.5H4v-13.5ZM4 9h16M8 14h4"
                        />
                    </svg>

                    <span>Expense Categories</span>
                </a>
            </div>
        @endcan

        {{-- Sales --}}
        @can('access-pos')
            <div>
                <p class="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Sales
                </p>

                {{-- Point of Sale --}}
                <a
                    href="{{ route('pos.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('pos.index'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('pos.index'),
                    ])
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M3.75 4.5h16.5v15h-16.5v-15ZM7.5 8.25h9M7.5 12h3m2.25 0h3.75m-9 3.75h9"
                        />
                    </svg>

                    <span>Point of Sale</span>
                </a>

                {{-- Sales History --}}
                <a
                    href="{{ route('pos.sales.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('pos.sales.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('pos.sales.*'),
                    ])
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M5.25 4.5h13.5v15H5.25v-15ZM8.25 8.25h7.5M8.25 12h7.5M8.25 15.75h4.5"
                        />
                    </svg>

                    <span>Sales History</span>
                </a>

                {{-- Cashier Shift History --}}
                @can('view-cashier-shifts')
                    <a
                        href="{{ route('pos.shifts.history.index') }}"
                        wire:navigate
                        @click="$dispatch('close-sidebar')"
                        @class([
                            'mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                            'bg-indigo-600 text-white' => request()->routeIs('pos.shifts.history.*'),
                            'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('pos.shifts.history.*'),
                        ])
                    >
                        <svg
                            class="h-5 w-5 shrink-0"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="1.8"
                                d="M12 8v4l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"
                            />
                        </svg>

                        <span>Cashier Shift History</span>
                    </a>
                @endcan
            </div>
        @endcan

        {{-- Reports --}}
        @can('view-reports')
            <div>
                <p class="mb-2 px-3 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    Reports
                </p>

                {{-- Sales Report --}}
                <a
                    href="{{ route('reports.sales.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('reports.sales.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('reports.sales.*'),
                    ])
                >
                    <svg
                        class="h-5 w-5 shrink-0"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M4 20h16M7 16v-5m5 5V5m5 11V8"
                        />
                    </svg>

                    <span>Sales Report</span>
                </a>

                {{-- Inventory Report --}}
                <a
                    href="{{ route('reports.inventory.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('reports.inventory.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('reports.inventory.*'),
                    ])
                >
                    <svg
                        class="h-5 w-5 shrink-0"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9ZM12 12l8-4.5M12 12v9m0-9L4 7.5"
                        />
                    </svg>

                    <span>Inventory Report</span>
                </a>

                {{-- Expense Report --}}
                <a
                    href="{{ route('reports.expenses.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('reports.expenses.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('reports.expenses.*'),
                    ])
                >
                    <svg
                        class="h-5 w-5 shrink-0"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M6 3h12v18l-3-2-3 2-3-2-3 2V3ZM9 7h6M9 11h6M9 15h3"
                        />
                    </svg>

                    <span>Expense Report</span>
                </a>

                {{-- Profit Report --}}
                <a
                    href="{{ route('reports.profit.index') }}"
                    wire:navigate
                    @click="$dispatch('close-sidebar')"
                    @class([
                        'mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-indigo-600 text-white' => request()->routeIs('reports.profit.*'),
                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('reports.profit.*'),
                    ])
                >
                    <svg
                        class="h-5 w-5 shrink-0"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="1.8"
                            d="M3 17l6-6 4 4 8-9m-6 0h6v6"
                        />
                    </svg>

                    <span>Profit Report</span>
                </a>
            </div>
        @endcan
    </nav>

    {{-- Account --}}
    <div class="shrink-0 border-t border-gray-800 p-3">
        <div class="mb-3 flex items-center gap-3 rounded-lg px-3 py-2">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gray-700 text-sm font-semibold uppercase">
                {{ substr(auth()->user()->name, 0, 1) }}
            </div>

            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-white">
                    {{ auth()->user()->name }}
                </p>

                <p class="truncate text-xs text-gray-400">
                    {{ auth()->user()->email }}
                </p>
            </div>
        </div>

        {{-- Profile --}}
        <a
            href="{{ route('profile') }}"
            wire:navigate
            @click="$dispatch('close-sidebar')"
            @class([
                'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm transition',
                'bg-gray-800 text-white' => request()->routeIs('profile'),
                'text-gray-300 hover:bg-gray-800 hover:text-white' => ! request()->routeIs('profile'),
            ])
        >
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.25a7.5 7.5 0 0 1 15 0"
                />
            </svg>

            <span>Profile</span>
        </a>

        {{-- Logout --}}
        <button
            type="button"
            wire:click="logout"
            wire:loading.attr="disabled"
            class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-sm text-gray-300 transition hover:bg-red-500/10 hover:text-red-400 disabled:cursor-not-allowed disabled:opacity-50"
        >
            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="1.8"
                    d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6A2.25 2.25 0 0 0 5.25 5.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15M18 15l3-3m0 0-3-3m3 3H9"
                />
            </svg>

            <span wire:loading.remove wire:target="logout">
                Logout
            </span>

            <span wire:loading wire:target="logout">
                Logging out...
            </span>
        </button>
    </div>
</aside>
