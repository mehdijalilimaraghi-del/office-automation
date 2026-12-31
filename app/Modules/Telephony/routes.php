<?php

use App\Modules\Telephony\Http\Controllers\DeviceAgentController;
use App\Modules\Telephony\Http\Controllers\DeviceController;
use App\Modules\Telephony\Http\Controllers\ModemController;
use App\Modules\Telephony\Http\Controllers\PbxController;
use App\Modules\Telephony\Http\Controllers\CallRecordController;
use App\Modules\Telephony\Http\Controllers\UnitTelephonyController;
use App\Modules\Telephony\Http\Middleware\AuthenticateTelephonyDevice;
use App\Modules\Telephony\Http\Middleware\EnsureTelephonyEnabled;
use Illuminate\Support\Facades\Route;

Route::middleware([EnsureTelephonyEnabled::class, 'web', 'auth', 'verified', 'can:telephony.access'])->prefix('telephony')->name('telephony.')->group(function (): void {
    Route::get('/presence', [\App\Modules\Telephony\Http\Controllers\PresenceController::class, 'index'])->name('presence');
    Route::get('/calls', [CallRecordController::class, 'index'])->name('calls.index');
    Route::get('/phonebook', [\App\Modules\Telephony\Http\Controllers\PhonebookController::class, 'index'])->name('phonebook.index');
    Route::get('/phonebook/create', [\App\Modules\Telephony\Http\Controllers\PhonebookController::class, 'create'])->name('phonebook.create');
    Route::get('/phonebook/{contact}/edit', [\App\Modules\Telephony\Http\Controllers\PhonebookController::class, 'edit'])->whereNumber('contact')->name('phonebook.edit');
    Route::post('/phonebook', [\App\Modules\Telephony\Http\Controllers\PhonebookController::class, 'store'])->name('phonebook.store');
    Route::put('/phonebook/responsible', [\App\Modules\Telephony\Http\Controllers\PhonebookController::class, 'assign'])->name('phonebook.assign');
    Route::put('/phonebook/{contact}', [\App\Modules\Telephony\Http\Controllers\PhonebookController::class, 'update'])->whereNumber('contact')->name('phonebook.update');
    Route::get('/directory', [\App\Modules\Telephony\Http\Controllers\DirectoryController::class, 'index'])->name('directory');
    Route::get('/calls/{record}/voicemail', [CallRecordController::class, 'voicemail'])->whereNumber('record')->name('calls.voicemail');
    Route::get('/unit-settings', [UnitTelephonyController::class, 'index'])->name('unit-settings');
    Route::put('/unit-settings/{department}', [UnitTelephonyController::class, 'update'])->whereNumber('department')->name('unit-settings.update');
});

Route::middleware([EnsureTelephonyEnabled::class, 'web', 'auth', 'verified', 'can:telephony.manage'])->prefix('telephony')->name('telephony.')->group(function (): void {
    Route::get('/fax-settings', [\App\Modules\Telephony\Http\Controllers\FaxController::class, 'settings'])->name('fax-settings');
    Route::post('/fax-settings', [\App\Modules\Telephony\Http\Controllers\FaxController::class, 'saveSettings'])->name('fax-settings.save');
    Route::get('/scenarios', [\App\Modules\Telephony\Http\Controllers\CallFlowController::class, 'index'])->name('scenarios');
    Route::post('/follow-up', [\App\Modules\Telephony\Http\Controllers\CallFlowController::class, 'saveFollowUp'])->name('follow-up.save');
    Route::post('/caller-display', [\App\Modules\Telephony\Http\Controllers\CallFlowController::class, 'saveCallerDisplay'])->name('caller-display.save');
    Route::post('/scenarios', [\App\Modules\Telephony\Http\Controllers\CallFlowController::class, 'save'])->name('scenarios.save');
    Route::get('/scenarios/audio/{role}', [\App\Modules\Telephony\Http\Controllers\CallFlowController::class, 'audio'])->name('scenarios.audio');
    Route::post('/scenarios/audio/{role}', [\App\Modules\Telephony\Http\Controllers\CallFlowController::class, 'upload'])->name('scenarios.audio.save');
    Route::delete('/scenarios/audio/{role}', [\App\Modules\Telephony\Http\Controllers\CallFlowController::class, 'removeAudio'])->name('scenarios.audio.remove');
    Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::post('/devices/{device}/revoke', [DeviceController::class, 'revoke'])->whereNumber('device')->name('devices.revoke');
    Route::post('/devices/{device}/pairing', [DeviceController::class, 'regenerate'])->whereNumber('device')->name('devices.pairing');
    Route::get('/extensions', [PbxController::class, 'index'])->name('extensions.index');
    Route::post('/outgoing', [PbxController::class, 'saveOutgoing'])->name('outgoing.save');
    Route::post('/extensions', [PbxController::class, 'store'])->name('extensions.store');
    Route::put('/extensions/{extension}', [PbxController::class, 'update'])->whereNumber('extension')->name('extensions.update');
    Route::get('/ivr', [PbxController::class, 'ivr'])->name('ivr');
    Route::get('/ivr/audio', [PbxController::class, 'audio'])->name('ivr.audio');
    Route::post('/ivr', [PbxController::class, 'saveIvr'])->name('ivr.save');
    Route::get('/configuration', [PbxController::class, 'download'])->name('configuration.download');
    Route::get('/', [ModemController::class, 'index'])->name('index');
    Route::get('/helper', [ModemController::class, 'helper'])->name('helper');
    Route::post('/discoveries', [ModemController::class, 'store'])->middleware('throttle:5,1')->name('discoveries.store');
    Route::get('/discoveries/{discovery}', [ModemController::class, 'show'])->whereNumber('discovery')->name('discoveries.show');
    Route::get('/discoveries/{discovery}/status', [ModemController::class, 'status'])->whereNumber('discovery')->name('discoveries.status');
    Route::put('/modem-selection', [ModemController::class, 'select'])->name('modems.select');
});
Route::post('/telephony/agent/reports/{token}', [ModemController::class, 'report'])
    ->where('token', '[a-f0-9]{64}')->middleware([EnsureTelephonyEnabled::class, 'throttle:10,1'])->name('telephony.agent.report');

Route::middleware([EnsureTelephonyEnabled::class, 'throttle:12,1'])
    ->post('/telephony/agent/pair', [DeviceAgentController::class, 'pair'])->name('telephony.agent.pair');
Route::middleware([EnsureTelephonyEnabled::class, AuthenticateTelephonyDevice::class, 'throttle:120,1'])
    ->prefix('telephony/agent')->name('telephony.agent.')->group(function (): void {
        Route::post('/crm-calls',[\App\Modules\Intelligence\Http\Controllers\CrmCallsController::class,'report'])->name('crm-calls');
        Route::post('/presence', [\App\Modules\Telephony\Http\Controllers\PresenceController::class, 'report'])->name('presence');
        Route::post('/heartbeat', [DeviceAgentController::class, 'heartbeat'])->name('heartbeat');
        Route::get('/caller-directory', [DeviceAgentController::class, 'callerDirectory'])->name('caller-directory');
        Route::post('/completions', [DeviceAgentController::class, 'completion'])->name('completions');
        Route::post('/faxes', [DeviceAgentController::class, 'faxCompletion'])->name('faxes');
        Route::post('/fax-jobs/claim', [\App\Modules\Telephony\Http\Controllers\FaxDispatchController::class, 'claim'])->name('fax-jobs.claim');
        Route::get('/fax-jobs/{job}/source', [\App\Modules\Telephony\Http\Controllers\FaxDispatchController::class, 'source'])->whereNumber('job')->name('fax-jobs.source');
        Route::post('/fax-jobs/{job}/start', [\App\Modules\Telephony\Http\Controllers\FaxDispatchController::class, 'start'])->whereNumber('job')->name('fax-jobs.start');
        Route::post('/fax-jobs/{job}/complete', [\App\Modules\Telephony\Http\Controllers\FaxDispatchController::class, 'complete'])->whereNumber('job')->name('fax-jobs.complete');
        Route::get('/configuration', [DeviceAgentController::class, 'configuration'])->name('configuration');
        Route::get('/prompts/{role}', [\App\Modules\Telephony\Http\Controllers\CallFlowController::class, 'audio'])->name('prompts');
    });

Route::middleware([EnsureTelephonyEnabled::class, 'web', 'auth', 'verified', 'can:telephony.fax'])->prefix('telephony/faxes')->name('telephony.faxes.')->group(function (): void {
    Route::get('/', [\App\Modules\Telephony\Http\Controllers\FaxController::class, 'index'])->name('index');
    Route::get('/dispatch', [\App\Modules\Telephony\Http\Controllers\FaxDispatchController::class, 'index'])->name('dispatch');
    Route::post('/dispatch', [\App\Modules\Telephony\Http\Controllers\FaxDispatchController::class, 'store'])->name('dispatch.store');
    Route::post('/dispatch/{job}/cancel', [\App\Modules\Telephony\Http\Controllers\FaxDispatchController::class, 'cancel'])->whereNumber('job')->name('dispatch.cancel');
    Route::post('/dispatch/{job}/resolve', [\App\Modules\Telephony\Http\Controllers\FaxDispatchController::class, 'resolve'])->whereNumber('job')->name('dispatch.resolve');
    Route::post('/dispatch/{job}/retry', [\App\Modules\Telephony\Http\Controllers\FaxDispatchController::class, 'retry'])->whereNumber('job')->name('dispatch.retry');
    Route::get('/{fax}', [\App\Modules\Telephony\Http\Controllers\FaxController::class, 'show'])->whereNumber('fax')->name('show');
    Route::get('/{fax}/document', [\App\Modules\Telephony\Http\Controllers\FaxController::class, 'document'])->whereNumber('fax')->name('document');
    Route::post('/{fax}/prepare-letter', [\App\Modules\Telephony\Http\Controllers\FaxController::class, 'prepareLetter'])->whereNumber('fax')->name('prepare-letter');
});
