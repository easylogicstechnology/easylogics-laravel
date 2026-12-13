<?php

use App\Http\Controllers\Society\AppInviteController;
use App\Http\Controllers\Society\GateController;
use App\Http\Controllers\Society\MemberAppController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

/* Society web pages for the ELT Society app. Loaded with the "web" group. */
Route::middleware(['auth', EnsureRole::class . ':Society'])->prefix('society/member-app')->name('society.memberApp.')->group(function () {
    Route::get('/notices', [MemberAppController::class, 'notices'])->name('notices');
    Route::post('/notices', [MemberAppController::class, 'storeNotice'])->name('notices.store');
    Route::post('/notices/{id}/remove', [MemberAppController::class, 'removeNotice'])->whereNumber('id')->name('notices.remove');
    Route::get('/complaints', [MemberAppController::class, 'complaints'])->name('complaints');
    Route::post('/complaints/{id}', [MemberAppController::class, 'updateComplaint'])->whereNumber('id')->name('complaints.update');

    // security guards, daily help / staff, gate registers
    Route::get('/guards', [GateController::class, 'guards'])->name('guards');
    Route::post('/guards', [GateController::class, 'storeGuard'])->name('guards.store');
    Route::post('/guards/{id}/toggle', [GateController::class, 'toggleGuard'])->whereNumber('id')->name('guards.toggle');
    Route::post('/guards/{id}/password', [GateController::class, 'resetGuardPassword'])->whereNumber('id')->name('guards.password');
    Route::post('/guards/{id}/email', [GateController::class, 'setGuardEmail'])->whereNumber('id')->name('guards.email');
    Route::get('/staff', [GateController::class, 'staff'])->name('staff');
    Route::post('/staff', [GateController::class, 'storeStaff'])->name('staff.store');
    Route::post('/staff/{id}/remove', [GateController::class, 'removeStaff'])->whereNumber('id')->name('staff.remove');
    Route::get('/gate-register', [GateController::class, 'register'])->name('register');
    Route::get('/gate-register/{id}/photo', [GateController::class, 'visitorPhoto'])->whereNumber('id')->name('register.photo');
    Route::post('/gate-register/{id}/photo/delete', [GateController::class, 'deleteVisitorPhoto'])->whereNumber('id')->name('register.photo.delete');

    // 13-12-2026: app download link + QR, e-mail it to members (preview first, then send in small batches)
    Route::get('/app-invite', [AppInviteController::class, 'index'])->name('appInvite');
    Route::get('/app-invite/preview', [AppInviteController::class, 'preview'])->name('appInvite.preview');
    Route::post('/app-invite/send', [AppInviteController::class, 'send'])->name('appInvite.send');
});
