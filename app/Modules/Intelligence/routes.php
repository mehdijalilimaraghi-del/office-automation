<?php

use App\Modules\Intelligence\Http\Controllers\CrmCallsController;
use App\Modules\Intelligence\Http\Controllers\IdentityController;
use App\Modules\Intelligence\Http\Controllers\IntegrationsController;
use App\Modules\Intelligence\Http\Controllers\PoliciesController;
use App\Modules\Intelligence\Http\Controllers\ReportsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('intelligence')->name('intelligence.')->group(function () {
    Route::get('/', [ReportsController::class, 'index'])->name('index');
    Route::get('/export', [ReportsController::class, 'export'])->name('export');
    Route::get('/sla', [PoliciesController::class, 'sla'])->name('sla');
    Route::post('/sla', [PoliciesController::class, 'saveSla'])->name('sla.store');
    Route::put('/sla/{policy}', [PoliciesController::class, 'saveSla'])->whereNumber('policy')->name('sla.update');
    Route::get('/rules', [PoliciesController::class, 'rules'])->name('rules');
    Route::post('/rules', [PoliciesController::class, 'saveRule'])->name('rules.store');
    Route::put('/rules/{rule}', [PoliciesController::class, 'saveRule'])->whereNumber('rule')->name('rules.update');
    Route::get('/templates', [PoliciesController::class, 'templates'])->name('templates');
    Route::post('/runs/{run}/retry', [PoliciesController::class, 'retry'])->whereNumber('run')->name('runs.retry');
});

Route::middleware(['web', 'auth'])->prefix('intelligence/integrations')->name('intelligence.integrations')->group(function () {
    Route::get('/', [IntegrationsController::class, 'index']);
    Route::post('/', [IntegrationsController::class, 'save'])->name('.store');
    Route::put('/{provider}', [IntegrationsController::class, 'save'])->whereNumber('provider')->name('.update');
});

Route::post('/intelligence/crm', [IntegrationsController::class, 'crm'])->middleware(['web', 'auth'])->name('intelligence.crm');

Route::middleware(['web', 'auth'])->prefix('intelligence/identity')->name('intelligence.identity')->group(function () {
    Route::get('/', [IdentityController::class, 'index']);
    Route::post('/', [IdentityController::class, 'save'])->name('.store');
    Route::put('/{provider}', [IdentityController::class, 'save'])->whereNumber('provider')->name('.update');
    Route::post('/{provider}/links', [IdentityController::class, 'link'])->whereNumber('provider')->name('.link');
});
Route::middleware(['web', 'guest', 'throttle:10,1'])->group(function () {
    Route::get('/organization-login/callback', [IdentityController::class, 'callback'])->block(10, 10)->name('intelligence.identity.callback');
    Route::get('/organization-login/{provider}', [IdentityController::class, 'start'])->whereNumber('provider')->block(10, 10)->name('intelligence.identity.start');
});

Route::middleware(['web', 'auth', 'verified', 'throttle:30,1'])->group(function () {
    Route::get('/intelligence/live-calls', [CrmCallsController::class, 'live'])->name('intelligence.live-calls');
    Route::get('/intelligence/calls/{call}/tasks', [CrmCallsController::class, 'tasks'])->whereNumber('call')->name('intelligence.calls.tasks');
    Route::post('/intelligence/calls/{call}/task', [CrmCallsController::class, 'link'])->whereNumber('call')->name('intelligence.calls.link');
});
