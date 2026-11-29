<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\MemberApp\AppPdf;
use App\Services\MemberApp\MemberContext;
use App\Services\MemberApp\MemberStatement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LedgerController extends Controller
{
    /** GET /api/v1/ledger?as_on=YYYY-MM-DD - statement whose closing balance equals "Dues From Members". */
    public function index(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $asOn = $request->query('as_on');
        if ($asOn !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $asOn)) {
            return response()->json(['message' => 'as_on must be YYYY-MM-DD'], 422);
        }

        return response()->json((new MemberStatement($m, MemberContext::currentFinancialYearId((int) $m->society_id)))->build($asOn));
    }

    /** GET /api/v1/ledger/pdf - the same statement as a printable PDF (download / share / view in the app). */
    public function pdf(Request $request)
    {
        $m = $request->attributes->get('appMember');
        try {
            $st = (new MemberStatement($m, MemberContext::currentFinancialYearId((int) $m->society_id)))->build();
            $pdf = AppPdf::render('member-app.ledger-pdf', [
                'society' => AppPdf::society((int) $m->society_id),
                'flat' => AppPdf::flat($m),
                'st' => $st,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Member app ledger PDF failed for member ' . $m->id . ': ' . $e->getMessage());

            return response()->json(['message' => 'The ledger PDF could not be made right now. Please try again later.'], 500);
        }
        $name = 'Ledger_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $m->flat_no) . '_' . date('Ymd') . '.pdf';

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="' . $name . '"']);
    }
}
