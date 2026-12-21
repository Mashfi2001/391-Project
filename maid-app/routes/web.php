<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function () {
        return match (auth()->user()->role) {
            'admin' => redirect()->route('admin.dashboard'),
            'maid' => redirect()->route('maid.dashboard'),
            default => redirect()->route('customer.dashboard'),
        };
    })->name('dashboard');

    Route::middleware('role:customer')->prefix('customer')->name('customer.')->group(function () {
        Route::livewire('dashboard', 'pages::customer.dashboard')->name('dashboard');
    });

    Route::middleware('role:maid')->prefix('maid')->name('maid.')->group(function () {
        Route::livewire('dashboard', 'pages::maid.dashboard')->name('dashboard');
    });

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::livewire('dashboard', 'pages::admin.dashboard')->name('dashboard');
    });
});

require __DIR__.'/settings.php';
