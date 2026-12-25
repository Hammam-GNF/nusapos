@php
    $pageTitles = [
        'dashboard' => 'Dashboard',

        'pos.index' => 'Point of Sale',
        'pos.sales.*' => 'Sales History',
        'pos.shifts.history.*' => 'Cashier Shift History',
        'customers.*' => 'Customers',

        'catalog.products.*' => 'Products',
        'catalog.categories.*' => 'Categories',
        'catalog.brands.*' => 'Brands',
        'catalog.units.*' => 'Units',

        'procurement.suppliers.*' => 'Suppliers',
        'procurement.purchases.*' => 'Purchase Orders',
        'procurement.goods-receipts.*' => 'Goods Receipts',

        'inventory.movements.*' => 'Stock Movement History',
        'inventory.adjustments.*' => 'Stock Adjustment',
        'inventory.show' => 'Product Inventory',
        'inventory.index' => 'Stock Overview',

        'expenses.categories.*' => 'Expense Categories',
        'expenses.index' => 'Expenses',

        'reports.sales.*' => 'Sales Report',
        'reports.inventory.*' => 'Inventory Report',
        'reports.expenses.*' => 'Expense Report',
        'reports.profit.*' => 'Profit Report',

        'payment-methods.*' => 'Payment Methods',
        'business.settings' => 'Business Settings',
        'profile' => 'Profile',
    ];

    $pageTitle = collect($pageTitles)
        ->first(
            fn ($title, $route) => request()->routeIs($route)
        ) ?? 'NusaPOS';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'NusaPOS') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>

    <body class="font-sans antialiased">
        <div
            x-data="{ sidebarOpen: false }"
            @close-sidebar.window="sidebarOpen = false"
            class="min-h-screen bg-gray-100"
        >
            {{-- Mobile Overlay --}}
            <div
                x-cloak
                x-show="sidebarOpen"
                x-transition.opacity
                @click="sidebarOpen = false"
                class="fixed inset-0 z-40 bg-gray-950/50 md:hidden"
            ></div>

            {{-- Sidebar --}}
            <div
                id="app-sidebar"
                class="fixed inset-y-0 left-0 z-50 w-64 -translate-x-full transform transition-transform duration-200 ease-in-out md:translate-x-0"
                :class="{
                    '-translate-x-full': !sidebarOpen,
                    'translate-x-0': sidebarOpen
                }"
            >
                <livewire:layout.sidebar />
            </div>

            {{-- Main Content --}}
            <div class="min-h-screen md:pl-64">
                {{-- Header --}}
                <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-gray-200 bg-white px-4 shadow-sm sm:px-6 lg:px-8">
                    <div class="flex min-w-0 items-center gap-3">
                        {{-- Mobile Menu --}}
                        <button
                            type="button"
                            @click="sidebarOpen = true"
                            class="inline-flex items-center justify-center rounded-lg p-2 text-gray-500 hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 md:hidden"
                            aria-label="Open navigation menu"
                            aria-controls="app-sidebar"
                            :aria-expanded="sidebarOpen.toString()"
                        >
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M4 6h16M4 12h16M4 18h16"
                                />
                            </svg>
                        </button>

                        {{-- Page Heading --}}
                        <div class="min-w-0">
                            @isset($header)
                                {{ $header }}
                            @else
                                <h1 class="truncate text-lg font-semibold text-gray-800">
                                    {{ $pageTitle }}
                                </h1>
                            @endisset
                        </div>
                    </div>

                    {{-- Account Menu --}}
                    <div class="ml-4 flex items-center gap-4">
                        {{-- Date and Time --}}
                        <div
                            x-data="{
                                dateText: '',
                                timeText: '',
                                timer: null,

                                init() {
                                    this.updateClock();

                                    this.timer = setInterval(() => {
                                        this.updateClock();
                                    }, 1000);
                                },

                                updateClock() {
                                    const now = new Date();

                                    const timezone = @js(config('app.timezone'));

                                    this.dateText = new Intl.DateTimeFormat('en-GB', {
                                        timeZone: timezone,
                                        weekday: 'long',
                                        day: 'numeric',
                                        month: 'long',
                                        year: 'numeric'
                                    }).format(now);

                                    this.timeText = new Intl.DateTimeFormat('en-GB', {
                                        timeZone: timezone,
                                        hour: '2-digit',
                                        minute: '2-digit',
                                        second: '2-digit',
                                        hourCycle: 'h23'
                                    }).format(now);
                                },

                                destroy() {
                                    clearInterval(this.timer);
                                }
                            }"
                            class="hidden text-right md:block"
                        >
                            <p
                                class="text-xs text-gray-500"
                                x-text="dateText"
                            ></p>

                            <p class="text-sm font-medium tabular-nums text-gray-700">
                                <span x-text="timeText"></span>

                                <span class="text-xs text-gray-500">
                                    {{ match (config('app.timezone')) {
                                        'Asia/Jakarta' => 'WIB',
                                        'Asia/Makassar' => 'WITA',
                                        'Asia/Jayapura' => 'WIT',
                                        default => config('app.timezone'),
                                    } }}
                                </span>
                            </p>
                        </div>

                        <livewire:layout.navigation />
                    </div>
                </header>

                {{-- Page Content --}}
                <main class="min-h-[calc(100vh-4rem)]">
                    {{ $slot }}
                </main>
            </div>
        </div>

        @livewireScripts
    </body>
</html>
