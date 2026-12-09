<?php

use App\Modules\Email\Http\Controllers\EmailAccountController as Accounts;
use App\Modules\Email\Http\Controllers\EmailDraftController as Drafts;
use App\Modules\Email\Http\Controllers\MailboxController as Mailbox;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'email.ready'])->prefix('email')->name('email.')->group(function (): void {
    Route::get('/', [Mailbox::class, 'index'])->name('index');
    Route::get('/settings', [Accounts::class, 'index'])->name('settings');
    Route::post('/accounts', [Accounts::class, 'store'])->name('accounts.store');
    Route::put('/accounts/{account}', [Accounts::class, 'update'])->name('accounts.update');
    Route::post('/accounts/{account}/test', [Accounts::class, 'test'])->middleware('throttle:6,1')->name('accounts.test');
    Route::put('/units/{department}/delegates', [Accounts::class, 'delegates'])->name('delegates');
    Route::get('/accounts/{account}/folders', [Mailbox::class, 'folders'])->middleware('throttle:60,1')->name('folders');
    Route::get('/accounts/{account}/messages', [Mailbox::class, 'messages'])->middleware('throttle:60,1')->name('messages');
    Route::get('/accounts/{account}/messages/{uid}', [Mailbox::class, 'show'])->whereNumber('uid')->name('message');
    Route::get('/accounts/{account}/messages/{uid}/attachments/{part}', [Mailbox::class, 'attachment'])->whereNumber(['uid', 'part'])->name('attachment');
    Route::post('/accounts/{account}/messages/{uid}', [Mailbox::class, 'change'])->whereNumber('uid')->name('change');
    Route::post('/accounts/{account}/messages/{uid}/reply', [Drafts::class, 'reply'])->whereNumber('uid')->name('reply');
    Route::get('/accounts/{account}/drafts', [Drafts::class, 'index'])->name('drafts.index');
    Route::get('/accounts/{account}/compose', [Drafts::class, 'create'])->name('compose');
    Route::post('/accounts/{account}/drafts', [Drafts::class, 'store'])->name('drafts.store');
    Route::get('/drafts/{draft}', [Drafts::class, 'edit'])->name('drafts.edit');
    Route::put('/drafts/{draft}', [Drafts::class, 'update'])->name('drafts.update');
    Route::post('/drafts/{draft}/send', [Drafts::class, 'send'])->name('drafts.send');
    Route::post('/drafts/{draft}/sent-copy', [Drafts::class, 'copySent'])->name('drafts.sent-copy');
    Route::delete('/drafts/{draft}', [Drafts::class, 'destroy'])->name('drafts.destroy');
    Route::get('/drafts/{draft}/attachments/{attachment}', [Drafts::class, 'attachment'])->name('drafts.attachment');
});
