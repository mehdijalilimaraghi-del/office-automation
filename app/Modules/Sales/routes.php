<?php

use App\Modules\Sales\Http\Controllers\DocumentController as Docs;
use App\Modules\Sales\Http\Controllers\SalesController as Sales;
use App\Modules\Sales\Http\Controllers\SalesReportController;
use App\Modules\Sales\Http\Controllers\TaxController;
use App\Modules\Sales\Http\Controllers\TaxSettingsController;
use App\Modules\Sales\Http\Middleware\EnsureSalesAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', EnsureSalesAccess::class])->prefix('sales')->name('sales.')->group(function () {
    Route::get('/', [Sales::class, 'index'])->name('index');
    Route::get('/reports', SalesReportController::class)->name('reports');
    Route::get('/tax', [TaxController::class, 'index'])->name('tax.index');
    Route::post('/tax/documents/{document}/send', [TaxController::class, 'send'])->whereNumber('document')->name('tax.send');
    Route::post('/tax/dispatches/{dispatch}/inquire', [TaxController::class, 'inquire'])->whereNumber('dispatch')->name('tax.inquire');
    Route::get('/settings', [Sales::class, 'settings'])->name('settings');
    Route::post('/settings/tax/check', [TaxSettingsController::class, 'check'])->name('tax.settings.check');
    Route::get('/settings/tax', [TaxSettingsController::class, 'show'])->name('tax.settings');
    Route::post('/settings/tax', [TaxSettingsController::class, 'save'])->name('tax.settings.save');
    Route::put('/settings', [Sales::class, 'saveSettings'])->name('settings.save');
    Route::get('/customers', [Sales::class, 'customers'])->name('customers.index');
    Route::get('/customers/create', [Sales::class, 'customerForm'])->name('customers.create');
    Route::post('/customers', [Sales::class, 'saveCustomer'])->name('customers.store');
    Route::get('/customers/{customer}', [Sales::class, 'customerShow'])->whereNumber('customer')->name('customers.show');
    Route::get('/customers/{customer}/edit', [Sales::class, 'customerForm'])->whereNumber('customer')->name('customers.edit');
    Route::put('/customers/{customer}', [Sales::class, 'saveCustomer'])->whereNumber('customer')->name('customers.update');
    Route::post('/customers/{customer}/activities', [Sales::class, 'activity'])->whereNumber('customer')->name('activities.store');
    Route::post('/customers/{customer}/opportunities', [Sales::class, 'opportunity'])->whereNumber('customer')->name('opportunities.store');
    Route::put('/customers/{customer}/opportunities/{opportunity}', [Sales::class, 'opportunity'])->whereNumber(['customer', 'opportunity'])->name('opportunities.update');
    Route::get('/catalog', [Docs::class, 'catalog'])->name('catalog');
    Route::post('/catalog', [Docs::class, 'catalogSave'])->name('catalog.store');
    Route::put('/catalog/{item}', [Docs::class, 'catalogSave'])->whereNumber('item')->name('catalog.update');
    Route::get('/documents', [Docs::class, 'index'])->name('documents.index');
    Route::get('/documents/create', [Docs::class, 'form'])->name('documents.create');
    Route::post('/documents', [Docs::class, 'save'])->name('documents.store');
    Route::get('/documents/{document}', [Docs::class, 'show'])->whereNumber('document')->name('documents.show');
    Route::get('/documents/{document}/edit', [Docs::class, 'form'])->whereNumber('document')->name('documents.edit');
    Route::put('/documents/{document}', [Docs::class, 'save'])->whereNumber('document')->name('documents.update');
    Route::post('/documents/{document}/submit', [Docs::class, 'submit'])->whereNumber('document')->name('documents.submit');
    Route::post('/documents/{document}/decision', [Docs::class, 'decide'])->whereNumber('document')->name('documents.decide');
    Route::post('/documents/{document}/accept', [Docs::class, 'accept'])->whereNumber('document')->name('documents.accept');
    Route::post('/documents/{document}/reference', [Docs::class, 'referenceInvoice'])->whereNumber('document')->name('documents.reference');
    Route::post('/documents/{document}/withdraw-reference', [Docs::class, 'withdrawReference'])->whereNumber('document')->name('documents.withdraw-reference');
    Route::post('/documents/{document}/convert', [Docs::class, 'convert'])->whereNumber('document')->name('documents.convert');
});
