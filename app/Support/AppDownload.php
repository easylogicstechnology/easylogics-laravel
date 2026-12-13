<?php

namespace App\Support;

/**
 * ELT Society Android app download (13-12-2026).
 *
 * Where the app files are looked for (first found wins):
 *   1. storage/app/downloads/<name>   uploaded on the server by hand (kept by every deploy)
 *   2. public/downloads/<name>        shipped with the deploy (git), built by elt_society_app\build-apk-download.bat
 * Files: ELT-Society.apk (64-bit, almost every phone) and ELT-Society-32bit.apk (very old phones).
 *
 * The QR code (public/images/elt-app-qr.svg / .png) always points to the public page /download-app.
 */
class AppDownload
{
    public const MAIN = 'ELT-Society.apk';
    public const OLD = 'ELT-Society-32bit.apk';

    public static function path(string $name = self::MAIN): string
    {
        $uploaded = storage_path('app/downloads/' . $name);

        return is_file($uploaded) ? $uploaded : public_path('downloads/' . $name);
    }

    /** What the download card and page show. */
    public static function info(): array
    {
        $f = self::path();
        $ready = is_file($f);

        return [
            'ready' => $ready,
            'sizeMb' => $ready ? round(filesize($f) / 1048576, 1) : null,
            'updated' => $ready ? date('d-m-Y', filemtime($f)) : null,
            'old' => is_file(self::path(self::OLD)),
            'pageUrl' => url('/download-app'),
            'apkUrl' => url('/download-app/apk'),
            'qrSvg' => asset('images/elt-app-qr.svg'),
            'qrPng' => asset('images/elt-app-qr.png'),
        ];
    }

    /**
     * Valid e-mail addresses in a member's e-mail field (it can hold "a@x.com, b@y.com" or "a@x.com / b@y.com").
     * Lower case, no duplicates, at most 3.
     */
    public static function emailsOf(?string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,;\/]+/', (string) $raw) as $p) {
            $e = strtolower(trim($p, " \t\n\r\0\x0B<>\"'"));
            if ($e !== '' && strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) && !in_array($e, $out, true)) {
                $out[] = $e;
            }
        }

        return array_slice($out, 0, 3);
    }
}
