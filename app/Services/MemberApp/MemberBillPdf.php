<?php

namespace App\Services\MemberApp;

use App\Models\MemberBillSummary;
use App\Services\Reports\MemberBillPrintReport;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\CakeUtil;
use App\Support\LegacySession;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * One member bill as a PDF for the app - the same report and the same layout as the website's Print Bill
 * (bill with the member's receipts, _member_bill_body), so the app shows the official bill.
 * Nothing is written to disk: the PDF bytes are returned.
 */
class MemberBillPdf
{
    public function render(MemberBillSummary $bill): string
    {
        $q = [
            'month' => $bill->month,
            'bill_from' => $bill->bill_no,
            'bill_to' => $bill->bill_no,
            'bill_type' => $bill->bill_type ?: 'reg',
            'billFormat' => 'full',
            'remove_details' => [],
            'unit_type' => 'Unit No',
            'words_type' => 'English',
        ];

        $fyId = $bill->financial_year_id !== null ? (int) $bill->financial_year_id : null;
        $data = (new MemberBillPrintReport((int) $bill->society_id, $fyId))->run($q);
        $data['printBillDetails'] = array_intersect_key($data['printBillDetails'] ?? [], [$bill->id => true]);
        if (empty($data['printBillDetails'])) {
            throw new \RuntimeException('Bill not found');
        }
        $data += [
            'q' => $q,
            'wordsFunction' => fn ($n) => \App\Support\BillWords::english($n),
            'html' => new \App\Support\LegacyHtml(),
            'utilObj' => new CakeUtil(),
            'societyObj' => new CakeUtil(),
            'session' => new LegacySession(),
        ];

        // The carried-over view reads "Auth.User.id" as the SOCIETY (web: the Society login). In the app the
        // member is logged in, so the society user stands in while the bill is drawn, then the member is put back.
        $memberUser = Auth::user();
        $societyUser = User::find((int) $bill->society_id);
        if ($societyUser) {
            Auth::setUser($societyUser);
        }
        set_error_handler(fn () => true);
        try {
            // the website's Print Bill layout (bill + receipt), as the society sees and prints it
            $html = view('society.reports.member-bill-app-pdf', $data)->render();
        } finally {
            restore_error_handler();
            if ($memberUser) {
                Auth::setUser($memberUser);
            }
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML(WhatsAppService::sanitizeHtmlForPdf($html))->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();

        // LOCAL testing only: keep the last bill so its look can be checked (never on the live server)
        if (app()->environment('local')) {
            @file_put_contents(storage_path('logs/app-bill-preview.pdf'), $pdf);
        }

        return $pdf;
    }
}
