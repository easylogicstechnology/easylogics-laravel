<?php

namespace App\Http\Controllers;

use App\Support\AppDownload;

/**
 * Public download page for the ELT Society Android app (APK, not on the Play Store):
 *   GET /download-app            page with the 3D QR card, download button and install steps
 *   GET /download-app/apk        the app file (64-bit, almost every phone)
 *   GET /download-app/apk?old=1  the 32-bit file for very old phones (only when uploaded)
 * Files: storage/app/downloads/ELT-Society.apk (+ optional ELT-Society-32bit.apk) - see App\Support\AppDownload.
 */
class AppDownloadController extends Controller
{
    public function page()
    {
        return view('app-download', ['app' => AppDownload::info()]);
    }

    public function apk()
    {
        $old = request()->boolean('old') && is_file(AppDownload::path(AppDownload::OLD));
        $file = AppDownload::path($old ? AppDownload::OLD : AppDownload::MAIN);
        abort_unless(is_file($file), 404, 'The app file is not uploaded yet.');

        return response()->download($file, $old ? 'ELT-Society-32bit.apk' : 'ELT-Society.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
