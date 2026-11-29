<?php

namespace App\Services\MemberApp;

use App\Services\WhatsApp\WhatsAppService;

/** Member app: turns one of the app's PDF views (ledger, receipt) into PDF bytes - A4, small file (font subset). */
class AppPdf
{
    public static function render(string $view, array $data): string
    {
        $html = view($view, $data)->render();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML(WhatsAppService::sanitizeHtmlForPdf($html))
            ->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();

        // LOCAL testing only: keep the last one of each kind so its look can be checked (never on the live server)
        if (app()->environment('local')) {
            @file_put_contents(storage_path('logs/app-preview-' . str_replace(['member-app.', '.'], ['', '-'], $view) . '.pdf'), $pdf);
        }

        return $pdf;
    }

    /** The society header every app PDF prints: name, registration, address, e-mail / phone. */
    public static function society(int $societyId): array
    {
        $s = \Illuminate\Support\Facades\DB::table('societies')->where('id', $societyId)->first();
        $get = fn ($c) => $s && isset($s->{$c}) ? trim(strip_tags((string) $s->{$c})) : '';

        return [
            'name' => $get('society_name'),
            'registration_no' => $get('registration_no'),
            'registration_date' => $get('registration_date'),
            'address' => $get('address'),
            'email' => $get('email_id'),
            'phone' => $get('telephone_no'),
        ];
    }

    /** "G2-G211", member name and building of the flat. */
    public static function flat($m): array
    {
        $wing = $m->wing_id ? \Illuminate\Support\Facades\DB::table('wings')->where('id', $m->wing_id)->value('wing_name') : null;
        $building = $m->building_id ? \Illuminate\Support\Facades\DB::table('buildings')->where('id', $m->building_id)->value('building_name') : null;

        return [
            'flat' => trim(($wing ? $wing . '-' : '') . $m->flat_no, '-'),
            'wing' => $wing,
            'building' => $building,
            'name' => trim(($m->member_prefix ? $m->member_prefix . ' ' : '') . $m->member_name),
        ];
    }
}
