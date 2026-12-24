<?php

use Livewire\Volt\Component;

new class extends Component
{
    //
}; ?>

@php
    $menuGroups = [
        [
            'label' => 'Sales',
            'icon' => 'M3 3h2l2.4 12h11.8l2-8H6
                       M9 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2
                       M18 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2',
            'items' => [
                [
                    'label' => 'Point of Sale',
                    'route' => 'pos.index',
                    'active' => ['pos.index'],
                    'gate' => 'access-pos',
                ],
                [
                    'label' => 'Sales History',
                    'route' => 'pos.sales.index',
                    'active' => ['pos.sales.*'],
                    'gate' => 'access-pos',
                ],
                [
                    'label' => 'Customers',
                    'route' => 'customers.index',
                    'active' => ['customers.*'],
                    'gate' => 'manage-customers',
                ],
                [
                    'label' => 'Cashier Shift History',
                    'route' => 'pos.shifts.history.index',
                    'active' => ['pos.shifts.history.*'],
                    'gate' => 'view-cashier-shifts',
                ],
                [
                    'label' => 'Payment Methods',
                    'route' => 'payment-methods.index',
                    'active' => ['payment-methods.*'],
                    'gate' => 'manage-payment-methods',
                ],
            ],
        ],
        [
            'label' => 'Catalog',
            'icon' => 'm12 3 9 5-9 5-9-5 9-5
                       M3 8v9l9 5 9-5V8
                       M12 13v9',
            'items' => [
                [
                    'label' => 'Products',
                    'route' => 'catalog.products.index',
                    'active' => ['catalog.products.*'],
                    'gate' => 'manage-catalog',
                ],
                [
                    'label' => 'Categories',
                    'route' => 'catalog.categories.index',
                    'active' => ['catalog.categories.*'],
                    'gate' => 'manage-catalog',
                ],
                [
                    'label' => 'Brands',
                    'route' => 'catalog.brands.index',
                    'active' => ['catalog.brands.*'],
                    'gate' => 'manage-catalog',
                ],
                [
                    'label' => 'Units',
                    'route' => 'catalog.units.index',
                    'active' => ['catalog.units.*'],
                    'gate' => 'manage-catalog',
                ],
            ],
        ],
        [
            'label' => 'Procurement',
            'icon' => 'M2 5h13v12H2z
                       M15 9h4l3 4v4h-7
                       M7 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4
                       M18 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4',
            'items' => [
                [
                    'label' => 'Suppliers',
                    'route' => 'procurement.suppliers.index',
                    'active' => ['procurement.suppliers.*'],
                    'gate' => 'manage-procurement',
                ],
                [
                    'label' => 'Purchase Orders',
                    'route' => 'procurement.purchases.index',
                    'active' => ['procurement.purchases.*'],
                    'gate' => 'manage-procurement',
                ],
                [
                    'label' => 'Goods Receipts',
                    'route' => 'procurement.goods-receipts.index',
                    'active' => ['procurement.goods-receipts.*'],
                    'gate' => 'manage-procurement',
                ],
            ],
        ],
        [
            'label' => 'Inventory',
            'icon' => 'M3 21V8l9-5 9 5v13
                       M7 21v-9h10v9
                       M7 16h10
                       M2 21h20',
            'items' => [
                [
                    'label' => 'Stock Overview',
                    'route' => 'inventory.index',
                    'active' => ['inventory.index', 'inventory.show'],
                    'gate' => 'view-inventory',
                ],
                [
                    'label' => 'Stock Movement History',
                    'route' => 'inventory.movements.index',
                    'active' => ['inventory.movements.*'],
                    'gate' => 'view-inventory',
                ],
                [
                    'label' => 'Stock Adjustment',
                    'route' => 'inventory.adjustments.create',
                    'active' => ['inventory.adjustments.*'],
                    'gate' => 'manage-inventory',
                ],
            ],
        ],
        [
            'label' => 'Expenses',
            'icon' => 'M20 8V5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h15V8H5
                       M20 12h-6v5h6
                       M16 14.5h.01',
            'items' => [
                [
                    'label' => 'Expenses',
                    'route' => 'expenses.index',
                    'active' => ['expenses.index'],
                    'gate' => 'manage-expenses',
                ],
                [
                    'label' => 'Expense Categories',
                    'route' => 'expenses.categories.index',
                    'active' => ['expenses.categories.*'],
                    'gate' => 'manage-expenses',
                ],
            ],
        ],
        [
            'label' => 'Reports',
            'icon' => 'M3 3v18h18
                       M7 16v-5
                       M12 16V7
                       M17 16V4',
            'items' => [
                [
                    'label' => 'Sales Report',
                    'route' => 'reports.sales.index',
                    'active' => ['reports.sales.*'],
                    'gate' => 'view-reports',
                ],
                [
                    'label' => 'Inventory Report',
                    'route' => 'reports.inventory.index',
                    'active' => ['reports.inventory.*'],
                    'gate' => 'view-reports',
                ],
                [
                    'label' => 'Expense Report',
                    'route' => 'reports.expenses.index',
                    'active' => ['reports.expenses.*'],
                    'gate' => 'view-reports',
                ],
                [
                    'label' => 'Profit Report',
                    'route' => 'reports.profit.index',
                    'active' => ['reports.profit.*'],
                    'gate' => 'view-reports',
                ],
            ],
        ],
    ];
@endphp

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
    <nav class="flex-1 overflow-y-auto px-3 py-6">
        {{-- Dashboard --}}
        @can('access-dashboard')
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
                <svg
                    class="h-5 w-5 shrink-0"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    viewBox="0 0 24 24"
                    aria-hidden="true"
                >
                    <path d="M3 10.5 12 3l9 7.5M5.25 9v11.25h13.5V9M9 20.25v-6h6v6" />
                </svg>

                <span>Dashboard</span>
            </a>
        @endcan

        <div class="my-4 border-t border-gray-800"></div>

        {{-- Menu Groups --}}
        <div class="space-y-1">
            @foreach ($menuGroups as $group)
                @php
                    $visibleItems = collect($group['items'])
                        ->filter(fn ($item) => auth()->user()->can($item['gate']))
                        ->values();

                    $groupActive = $visibleItems->contains(
                        fn ($item) => request()->routeIs(...$item['active'])
                    );
                @endphp

                @if ($visibleItems->isNotEmpty())
                    <div
                        wire:key="sidebar-group-{{ \Illuminate\Support\Str::slug($group['label']) }}"
                        x-data="{ open: @js($groupActive) }"
                    >
                        {{-- Group Toggle --}}
                        <button
                            type="button"
                            @click="open = !open"
                            :aria-expanded="open.toString()"
                            @class([
                                'flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-semibold transition',
                                'bg-gray-800 text-white' => $groupActive,
                                'text-gray-300 hover:bg-gray-800 hover:text-white' => ! $groupActive,
                            ])
                        >
                            <svg
                                class="h-5 w-5 shrink-0"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path d="{{ $group['icon'] }}" />
                            </svg>

                            <span class="flex-1">
                                {{ $group['label'] }}
                            </span>

                            <svg
                                class="h-4 w-4 shrink-0 text-gray-400 transition-transform duration-200"
                                :class="{ 'rotate-90': open }"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path d="m9 18 6-6-6-6" />
                            </svg>
                        </button>

                        {{-- Group Items --}}
                        <div
                            x-show="open"
                            x-cloak
                            class="ml-5 mt-1 space-y-1 border-l border-gray-700 pl-3"
                        >
                            @foreach ($visibleItems as $item)
                                @php
                                    $itemActive = request()->routeIs(...$item['active']);
                                @endphp

                                <a
                                    href="{{ route($item['route']) }}"
                                    wire:navigate
                                    @click="$dispatch('close-sidebar')"
                                    @if ($itemActive) aria-current="page" @endif
                                    @class([
                                        'flex items-center rounded-lg px-3 py-2 text-sm transition',
                                        'bg-indigo-600 font-medium text-white' => $itemActive,
                                        'text-gray-300 hover:bg-gray-800 hover:text-white' => ! $itemActive,
                                    ])
                                >
                                    {{ $item['label'] }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    </nav>
</aside>
