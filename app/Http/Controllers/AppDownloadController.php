<?php

namespace App\Http\Controllers;

/**
 * Public download page for the ELT Society Android app (APK, not on the Play Store yet):
 *   GET /download-app      page with the button and install steps
 *   GET /download-app/apk  the file itself
 * The APK is NOT in git (52 MB, changes with every build): upload it on the server to
 *   storage/app/downloads/ELT-Society.apk   (CloudPanel File Manager, or scp)
 * It is kept by every deploy (storage/ is never reset).
 */
class AppDownloadController extends Controller
{
    private function file(): string
    {
        return storage_path('app/downloads/ELT-Society.apk');
    }

    public function page()
    {
        $f = $this->file();
        $ready = is_file($f);

        return view('app-download', [
            'ready' => $ready,
            'sizeMb' => $ready ? round(filesize($f) / 1048576, 1) : null,
            'updated' => $ready ? date('d-m-Y', filemtime($f)) : null,
        ]);
    }

    public function apk()
    {
        abort_unless(is_file($this->file()), 404, 'The app file is not uploaded yet.');

        return response()->download($this->file(), 'ELT-Society.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
