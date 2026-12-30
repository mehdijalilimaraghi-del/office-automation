<?php

use App\Modules\Payroll\Http\Controllers\PayrollController;
use App\Modules\Payroll\Http\Controllers\PayrollPrintController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('payroll')->name('payroll.')->group(function () {
    Route::get('/', [PayrollController::class, 'index'])->name('index');
    Route::get('/mine', [PayrollController::class, 'mine'])->name('mine');
    Route::get('/print-center', [PayrollPrintController::class, 'center'])->name('print.center');
    Route::post('/print-center/batch', [PayrollPrintController::class, 'batch'])->name('print.batch');
    Route::get('/print-center/logo', [PayrollPrintController::class, 'logo'])->name('print.logo');
    Route::get('/print-center/employees/{user}', [PayrollPrintController::class, 'employee'])->whereNumber('user')->name('print.employee');
    Route::put('/print-center/employees/{user}/profile', [PayrollPrintController::class, 'profile'])->whereNumber('user')->name('print.profile');
    Route::post('/print-center/employees/{user}/settlement/preview', [PayrollPrintController::class, 'preview'])->whereNumber('user')->name('print.settlement.preview');
    Route::put('/print-center/employees/{user}/settlement', [PayrollPrintController::class, 'settlement'])->whereNumber('user')->name('print.settlement.save');
    Route::put('/print-center/slips/{slip}/allocation', [PayrollPrintController::class, 'allocation'])->whereNumber('slip')->name('print.allocation');
    Route::get('/slips/{slip}', [PayrollController::class, 'slip'])->whereNumber('slip')->name('slip');
    Route::get('/slips/{slip}/logo', [PayrollController::class, 'slipLogo'])->whereNumber('slip')->name('slip.logo');
    Route::get('/settings', [PayrollController::class, 'settings'])->name('settings');
    Route::put('/settings', [PayrollController::class, 'saveSettings'])->name('settings.save');
    Route::post('/tax-brackets', [PayrollController::class, 'taxBracket'])->name('tax.save');
    Route::post('/holidays', [PayrollController::class, 'holiday'])->name('holidays.save');
    Route::get('/holidays/preview', [PayrollController::class, 'previewHolidays'])->name('holidays.preview');
    Route::post('/holidays/import', [PayrollController::class, 'importHolidays'])->name('holidays.import');
    Route::get('/links', [PayrollController::class, 'links'])->name('links');
    Route::post('/links', [PayrollController::class, 'link'])->name('links.save');
    Route::post('/entries', [PayrollController::class, 'saveEntry'])->name('entries.save');
    Route::post('/salary/year', [PayrollController::class, 'saveAnnualSalaries'])->name('salary.year.save');
    Route::post('/attendance/entries', [PayrollController::class, 'saveAttendance'])->name('attendance.save');
    Route::post('/movements', [PayrollController::class, 'movement'])->name('movements.save');
    Route::post('/publish', [PayrollController::class, 'publish'])->name('publish');
    Route::get('/attendance/export', [PayrollController::class, 'export'])->name('attendance.export');
    Route::get('/attendance/print', [PayrollController::class, 'printAttendance'])->name('attendance.print');
    Route::post('/attendance/import', [PayrollController::class, 'import'])->name('attendance.import');
});
