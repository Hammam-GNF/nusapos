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

Route::view('dashboard', 'dashboard')
    ->middleware([
        'auth',
        'store.setup.complete',
        'verified',
        'can:access-dashboard',
    ])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
