<?php

use App\Http\Controllers\InstallController;
use App\Http\Controllers\PaymentPageController;
use App\Http\Controllers\PublicPageController;
use Illuminate\Support\Facades\Route;

// The backend has no public website; send visitors to the admin panel.
Route::redirect('/', '/admin');

// Browser installer for hosts without a terminal (404 once installed).
Route::controller(InstallController::class)->prefix('install')->name('install.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'store')->name('store');
});

// Public information pages (About, Terms, Privacy...), e.g. for the app store listings.
Route::get('pages/{slug}', PublicPageController::class)->name('pages.show');

// Public live trip page for a rider's trusted contacts.
Route::view('trip/{token}', 'share.trip')->where('token', '[A-Za-z0-9]{40}')->name('trip-share');

// Hosted checkout returns (the apps close their web view when they reach these URLs).
Route::controller(PaymentPageController::class)->prefix('payments')->name('payments.')->group(function () {
    Route::get('cards/return', 'cardSaved')->name('cards.return');
    Route::get('{payment:uuid}/return', 'return')->whereUuid('payment')->middleware('throttle:gateway-callbacks')->name('return');

    // Demo gateway (RIDEX_DEMO_MODE only): signed, expiring links created at checkout.
    Route::middleware('signed')->group(function () {
        Route::get('demo/{payment:uuid}', 'demo')->whereUuid('payment')->name('demo');
        Route::post('demo/{payment:uuid}', 'demoSubmit')->whereUuid('payment')->name('demo.submit');
    });
});
