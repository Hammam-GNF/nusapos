<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::view('/', 'welcome');

Route::middleware([
    'auth',
    'can:manage-business-settings',
    'store.setup.complete',
])->group(function () {
    Volt::route('store/setup', 'pages.store.setup')
        ->name('store.setup');
});

Volt::route('dashboard', 'pages.dashboard.index')
    ->middleware([
        'auth',
        'store.setup.complete',
        'verified',
        'can:access-dashboard',
    ])
    ->name('dashboard');

Route::middleware([
    'auth',
    'store.setup.complete',
    'verified',
    'can:manage-business-settings',
])->prefix('business')->name('business.')->group(function () {
    Volt::route('settings', 'pages.business.settings')
        ->name('settings');
});

Route::middleware([
    'auth',
    'store.setup.complete',
    'verified',
    'can:manage-catalog',
])->prefix('catalog')->name('catalog.')->group(function () {
    Volt::route('categories', 'pages.catalog.categories.index')
        ->name('categories.index');

    Volt::route('brands', 'pages.catalog.brands.index')
        ->name('brands.index');

    Volt::route('units', 'pages.catalog.units.index')
        ->name('units.index');

    Volt::route('products', 'pages.catalog.products.index')
        ->name('products.index');
});

Route::middleware([
    'auth',
    'store.setup.complete',
    'verified',
    'can:manage-customers',
])->prefix('customers')->name('customers.')->group(function () {
    Volt::route('/', 'pages.customers.index')
        ->name('index');

    Volt::route('/{customer}', 'pages.customers.show')
        ->name('show');
});

Route::middleware([
    'auth',
    'store.setup.complete',
    'verified',
    'can:manage-payment-methods',
])->prefix('payment-methods')->name('payment-methods.')->group(function () {
    Volt::route('/', 'pages.payment-methods.index')
        ->name('index');
});

Route::middleware([
    'auth',
    'store.setup.complete',
    'verified',
    'can:manage-procurement',
])->prefix('procurement')->name('procurement.')->group(function () {
    Volt::route('suppliers', 'pages.procurement.suppliers.index')
        ->name('suppliers.index');

    Volt::route('purchases', 'pages.procurement.purchases.index')
        ->name('purchases.index');

    Volt::route('purchases/create', 'pages.procurement.purchases.create')
        ->name('purchases.create');

    Volt::route('purchases/{purchase}/edit', 'pages.procurement.purchases.edit')
        ->name('purchases.edit');

    Volt::route('purchases/{purchase}/receive', 'pages.procurement.goods-receipts.create')
        ->name('purchases.receive');

    Volt::route('goods-receipts', 'pages.procurement.goods-receipts.index')
        ->name('goods-receipts.index');

    Volt::route('purchases/{purchase}', 'pages.procurement.purchases.show')
        ->name('purchases.show');

    Volt::route('goods-receipts/{goodsReceipt}', 'pages.procurement.goods-receipts.show')
        ->name('goods-receipts.show');
});

Route::middleware([
    'auth',
    'store.setup.complete',
    'verified',
    'can:view-inventory',
])->prefix('inventory')->name('inventory.')->group(function () {
    Volt::route('/', 'pages.inventory.index')
        ->name('index');

    Volt::route('/movements', 'pages.inventory.movements.index')
        ->name('movements.index');

    Route::middleware('can:manage-inventory')->group(function () {
        Volt::route('/adjustments/create', 'pages.inventory.adjustments.create')
            ->name('adjustments.create');
    });

    Volt::route('/{product}', 'pages.inventory.show')
        ->name('show');
});

Route::middleware([
    'auth',
    'store.setup.complete',
    'verified',
    'can:access-pos',
])->prefix('pos')->name('pos.')->group(function () {
    Volt::route('/', 'pages.sales.pos')
        ->name('index');

    Volt::route('/sales', 'pages.sales.history.index')
        ->name('sales.index');

    Volt::route('/sales/{sale}', 'pages.sales.history.show')
        ->name('sales.show');

    Route::middleware('can:view-cashier-shifts')->group(function () {
        Volt::route('/shifts/history', 'pages.shifts.history.index')
            ->name('shifts.history.index');

        Volt::route('/shifts/history/{cashierShift}', 'pages.shifts.history.show')
            ->name('shifts.history.show');
    });
});

Route::middleware([
    'auth',
    'store.setup.complete',
    'verified',
    'can:manage-expenses',
])->prefix('expenses')->name('expenses.')->group(function () {
    Volt::route('/', 'pages.expenses.index')
        ->name('index');

    Volt::route('categories', 'pages.expenses.categories.index')
        ->name('categories.index');
});

Route::middleware([
    'auth',
    'store.setup.complete',
    'verified',
    'can:view-reports',
])->prefix('reports')->name('reports.')->group(function () {
    Volt::route('sales', 'pages.reports.sales.index')
        ->name('sales.index');

    Volt::route('inventory', 'pages.reports.inventory.index')
        ->name('inventory.index');

    Volt::route('expenses', 'pages.reports.expenses.index')
        ->name('expenses.index');

    Volt::route('profit', 'pages.reports.profit.index')
    ->name('profit.index');
});

Route::middleware([
    'auth',
    'store.setup.complete',
    'verified',
    'can:manage-users',
])->prefix('users')->name('users.')->group(function () {
    Volt::route('/', 'pages.users.index')
        ->name('index');
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
