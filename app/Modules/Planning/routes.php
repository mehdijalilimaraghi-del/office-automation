<?php

use App\Modules\Planning\Http\Controllers\MeetingController as Meetings;
use App\Modules\Planning\Http\Controllers\SearchController;
use App\Modules\Planning\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('planning')->name('planning.')->group(function () {
    Route::get('/search', SearchController::class)->name('search');
    Route::get('/workspace', [WorkspaceController::class, 'index'])->name('workspace');
    Route::get('/task-planning', [WorkspaceController::class, 'tasks'])->name('task-planning');
    Route::post('/hierarchy', [WorkspaceController::class, 'hierarchy'])->name('hierarchy');
    Route::post('/recurrences', [WorkspaceController::class, 'recur'])->name('recurrences.store');
    Route::put('/recurrences/{recurrence}', [WorkspaceController::class, 'changeRecurrence'])->whereNumber('recurrence')->name('recurrences.update');

    Route::get('/', [Meetings::class, 'index'])->name('index');
    Route::get('/tasks', [Meetings::class, 'tasks'])->name('tasks');
    Route::get('/calendar.ics', [Meetings::class, 'calendar'])->name('calendar');
    Route::get('/meetings/create', [Meetings::class, 'form'])->name('meetings.create');
    Route::post('/meetings', [Meetings::class, 'save'])->name('meetings.store');
    Route::get('/meetings/{meeting}', [Meetings::class, 'show'])->whereNumber('meeting')->name('meetings.show');
    Route::get('/meetings/{meeting}/edit', [Meetings::class, 'form'])->whereNumber('meeting')->name('meetings.edit');
    Route::put('/meetings/{meeting}', [Meetings::class, 'save'])->whereNumber('meeting')->name('meetings.update');
    Route::post('/meetings/{meeting}/response', [Meetings::class, 'respond'])->whereNumber('meeting')->name('meetings.respond');
    Route::post('/meetings/{meeting}/state', [Meetings::class, 'transition'])->whereNumber('meeting')->name('meetings.transition');
    Route::post('/meetings/{meeting}/minutes', [Meetings::class, 'minutes'])->whereNumber('meeting')->name('meetings.minutes');
    Route::post('/meetings/{meeting}/tasks', [Meetings::class, 'task'])->whereNumber('meeting')->name('meetings.tasks');
});
