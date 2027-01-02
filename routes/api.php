<?php

use App\Http\Controllers\Api\V1;
use App\Http\Middleware\AppThrottle;
use App\Http\Middleware\AuthenticateAppMember;
use App\Http\Middleware\AuthenticateAppRole;
use App\Http\Middleware\CheckAppRights;
use Illuminate\Support\Facades\Route;

/*
| ELT Society mobile app API. Served under /api/v1, no session, no cookies:
| the app sends "Authorization: Bearer <token>". One login for three roles (member, admin, guard);
| each role's routes check the token's kind. Accounting tables are only read; the writes are app tokens,
| notices / complaints and the gate tables (visitors, staff attendance, guard duty).
| CheckAppRights (after the login check) applies the Super Admin / reseller ELT APP rights to every route.
*/
Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [V1\AuthController::class, 'login'])->middleware(AppThrottle::class . ':10,1');
    Route::post('/auth/logout', [V1\AuthController::class, 'logout'])->middleware(AppThrottle::class . ':30,1');

    // e-mail + 6-digit code login (the app's login screen)
    Route::post('/auth/email/send', [V1\EmailLoginController::class, 'send'])->middleware(AppThrottle::class . ':5,1');
    // TrustPe online payment: the phone's browser opens a signed link; TrustPe posts the result back (no app token here)
    Route::get('/pay/trustpe/{order}', [V1\PaymentController::class, 'payPage'])->where('order', 'ORD[0-9]+')->name('trustpe.pay')->middleware(AppThrottle::class . ':30,1');
    Route::get('/pay/trustpe-kit-test', [V1\PaymentController::class, 'kitTest'])->middleware(AppThrottle::class . ':10,1');
    Route::post('/pay/trustpe/return', [V1\PaymentController::class, 'returnUrl'])->name('trustpe.return')->middleware(AppThrottle::class . ':60,1');

    // visitor photo inside the phone notification: signed link, valid only until the owner's answer time is over
    Route::get('/push-photo/{id}', [V1\PushController::class, 'photo'])->whereNumber('id')->name('push.photo')->middleware(['signed', AppThrottle::class . ':120,1']);
    // the owner's phone says "visitor alert arrived" (signed link inside the alert), so the guard knows whether to call
    Route::post('/push-ack/{id}', [V1\PushController::class, 'ack'])->whereNumber('id')->name('push.ack')->middleware(['signed', AppThrottle::class . ':120,1']);
    // Firebase gave the phone a new token: move it (works logged out, the old token is the proof)
    Route::post('/push/token/refresh', [V1\PushController::class, 'refresh'])->middleware(AppThrottle::class . ':20,1');
    Route::post('/auth/email/verify', [V1\EmailLoginController::class, 'verify'])->middleware(AppThrottle::class . ':10,1');

    // ---- society member (X-Member-Id picks the flat)
    Route::middleware([AuthenticateAppMember::class, CheckAppRights::class . ':member', AppThrottle::class . ':120,1'])->group(function () {
        Route::get('/app-rights', [V1\AppRightsController::class, 'show']);
        Route::get('/me', [V1\MemberController::class, 'me']);
        Route::get('/dashboard', [V1\MemberController::class, 'dashboard']);

        Route::get('/bills', [V1\BillController::class, 'index']);
        Route::get('/bills/{id}', [V1\BillController::class, 'show'])->whereNumber('id');
        Route::get('/bills/{id}/pdf', [V1\BillController::class, 'pdf'])->whereNumber('id')->middleware(AppThrottle::class . ':20,1');

        Route::get('/receipts', [V1\ReceiptController::class, 'index']);
        Route::get('/receipts/{id}/pdf', [V1\ReceiptController::class, 'pdf'])->whereNumber('id')->middleware(AppThrottle::class . ':20,1');
        Route::get('/ledger', [V1\LedgerController::class, 'index']);
        Route::get('/ledger/pdf', [V1\LedgerController::class, 'pdf'])->middleware(AppThrottle::class . ':20,1');

        Route::get('/notices', [V1\NoticeController::class, 'index']);
        Route::get('/notices/{id}', [V1\NoticeController::class, 'show'])->whereNumber('id');

        Route::get('/complaints', [V1\ComplaintController::class, 'index']);
        Route::post('/complaints', [V1\ComplaintController::class, 'store'])->middleware(AppThrottle::class . ':10,1');
        Route::get('/complaints/{id}', [V1\ComplaintController::class, 'show'])->whereNumber('id');

        Route::get('/visitors', [V1\VisitorController::class, 'index']);
        Route::post('/visitors/{id}/allow', [V1\VisitorController::class, 'allow'])->whereNumber('id');
        Route::post('/visitors/{id}/deny', [V1\VisitorController::class, 'deny'])->whereNumber('id');
        Route::get('/visitors/{id}/photo', [V1\VisitorController::class, 'photo'])->whereNumber('id');
        Route::get('/visitors/history', [V1\VisitorController::class, 'history']);
        Route::get('/visitors/incoming', [V1\VisitorController::class, 'incoming']);
        Route::post('/visitors/{id}/leave-at-gate', [V1\VisitorController::class, 'leaveAtGate'])->whereNumber('id');
        Route::get('/push/config', [V1\PushController::class, 'config']);
        Route::post('/push/token', [V1\PushController::class, 'memberToken'])->middleware(AppThrottle::class . ':20,1');
        Route::post('/push/token/remove', [V1\PushController::class, 'remove'])->middleware(AppThrottle::class . ':20,1');
        Route::get('/visitors/{id}', [V1\VisitorController::class, 'show'])->whereNumber('id');
        Route::get('/my-staff', [V1\VisitorController::class, 'myStaff']);
        Route::get('/society', [V1\SocietyInfoController::class, 'show']);
        Route::get('/payments/config', [V1\PaymentController::class, 'config']);
        Route::post('/payments/trustpe/start', [V1\PaymentController::class, 'start'])->middleware(AppThrottle::class . ':10,1');
        Route::get('/payments', [V1\PaymentController::class, 'index']);
        Route::get('/payments/{order}', [V1\PaymentController::class, 'show'])->where('order', 'ORD[0-9]+');
        // Direct UPI (no gateway): the member pays the society's own UPI ID and submits the UTR; the society verifies the bank credit
        Route::post('/payments/upi/start', [V1\UpiPaymentController::class, 'start'])->middleware(AppThrottle::class . ':10,1');
        Route::get('/payments/upi', [V1\UpiPaymentController::class, 'index']);
        Route::get('/payments/upi/{ref}', [V1\UpiPaymentController::class, 'show'])->where('ref', 'ELT[0-9]+');
        Route::post('/payments/upi/{ref}/utr', [V1\UpiPaymentController::class, 'submitUtr'])->where('ref', 'ELT[0-9]+')->middleware(AppThrottle::class . ':10,1');
        Route::get('/gate-passes', [V1\GatePassController::class, 'index']);
        Route::post('/gate-passes', [V1\GatePassController::class, 'store'])->middleware(AppThrottle::class . ':20,1');
        Route::post('/gate-passes/{id}/cancel', [V1\GatePassController::class, 'cancel'])->whereNumber('id');
    });

    // ---- security guard
    Route::prefix('guard')->middleware([AuthenticateAppRole::class . ':guard', CheckAppRights::class . ':guard', AppThrottle::class . ':180,1'])->group(function () {
        Route::get('/app-rights', [V1\AppRightsController::class, 'show']);
        Route::get('/dashboard', [V1\GuardController::class, 'dashboard']);
        Route::get('/flats', [V1\GuardController::class, 'flats']);
        Route::get('/visitors', [V1\GuardController::class, 'visitors']);
        Route::post('/visitors', [V1\GuardController::class, 'storeVisitor'])->middleware(AppThrottle::class . ':40,1');
        Route::get('/visitor-lookup', [V1\GuardController::class, 'visitorLookup']);
        Route::get('/photo-config', [V1\GuardController::class, 'photoConfig']);
        Route::get('/visitors/history', [V1\GuardController::class, 'history']);
        Route::get('/visitors/pending', [V1\GuardController::class, 'pending']);
        Route::get('/push/config', [V1\PushController::class, 'config']);
        Route::post('/push/token', [V1\PushController::class, 'guardToken'])->middleware(AppThrottle::class . ':20,1');
        Route::post('/push/token/remove', [V1\PushController::class, 'remove'])->middleware(AppThrottle::class . ':20,1');
        Route::get('/parking', [V1\GuardController::class, 'parking']);
        Route::get('/gate-settings', [V1\GuardController::class, 'gateSettings']);
        Route::post('/visitors/{id}/photo', [V1\GuardController::class, 'uploadPhoto'])->whereNumber('id')->middleware(AppThrottle::class . ':30,1');
        Route::get('/visitors/{id}/photo', [V1\GuardController::class, 'photo'])->whereNumber('id');
        Route::post('/visitors/{id}/allow-by-call', [V1\GuardController::class, 'allowByCall'])->whereNumber('id');
        Route::post('/visitors/{id}/in', [V1\GuardController::class, 'markIn'])->whereNumber('id');
        Route::post('/visitors/{id}/out', [V1\GuardController::class, 'markOut'])->whereNumber('id');
        Route::post('/visitors/{id}/cancel', [V1\GuardController::class, 'cancel'])->whereNumber('id');
        Route::post('/pass-check', [V1\GuardController::class, 'passCheck'])->middleware(AppThrottle::class . ':30,1');
        Route::get('/staff', [V1\GuardController::class, 'staff']);
        Route::post('/staff/{id}/in', [V1\GuardController::class, 'staffIn'])->whereNumber('id');
        Route::post('/staff/{id}/out', [V1\GuardController::class, 'staffOut'])->whereNumber('id');
        Route::get('/duty', [V1\GuardController::class, 'dutyHistory']);
        Route::post('/duty/in', [V1\GuardController::class, 'dutyIn']);
        Route::post('/duty/out', [V1\GuardController::class, 'dutyOut']);
    });

    // ---- society admin (the society's website login)
    Route::prefix('admin')->middleware([AuthenticateAppRole::class . ':admin', CheckAppRights::class . ':admin', AppThrottle::class . ':120,1'])->group(function () {
        Route::get('/app-rights', [V1\AppRightsController::class, 'show']);
        Route::get('/dashboard', [V1\AdminController::class, 'dashboard']);
        Route::get('/visitors', [V1\AdminController::class, 'visitors']);
        Route::get('/visitors/{id}/photo', [V1\AdminController::class, 'visitorPhoto'])->whereNumber('id');
        Route::post('/visitors/{id}/photo/delete', [V1\AdminController::class, 'deleteVisitorPhoto'])->whereNumber('id');
        Route::get('/photo-settings', [V1\AdminController::class, 'photoSettings']);
        Route::post('/photo-settings', [V1\AdminController::class, 'savePhotoSettings']);
        Route::get('/visitors/history', [V1\AdminController::class, 'visitorHistory']);
        Route::get('/parking', [V1\AdminController::class, 'parking']);
        Route::post('/parking/slots', [V1\AdminController::class, 'addParkingSlots']);
        Route::post('/parking/slots/{id}/block', [V1\AdminController::class, 'blockParkingSlot'])->whereNumber('id');
        Route::post('/parking/slots/{id}/unblock', [V1\AdminController::class, 'unblockParkingSlot'])->whereNumber('id');
        Route::get('/parking/history', [V1\AdminController::class, 'parkingHistory']);
        Route::get('/gate-settings', [V1\AdminController::class, 'gateSettings']);
        Route::post('/gate-settings', [V1\AdminController::class, 'saveGateSettings']);
        Route::get('/gates', [V1\AdminController::class, 'gates']);
        Route::post('/gates', [V1\AdminController::class, 'addGate']);
        Route::get('/attendance', [V1\AdminController::class, 'attendance']);
        Route::get('/guards', [V1\AdminController::class, 'guards']);
        Route::get('/complaints', [V1\AdminController::class, 'complaints']);
        Route::post('/complaints/{id}', [V1\AdminController::class, 'updateComplaint'])->whereNumber('id');
    });
});
