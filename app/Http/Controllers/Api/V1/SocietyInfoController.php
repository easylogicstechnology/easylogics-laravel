<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GateVisitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Member app: the society's own details (Society information page) and this flat's parking (Parking page). Read-only. */
class SocietyInfoController extends Controller
{
    /** GET /api/v1/society */
    public function show(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $sid = (int) $m->society_id;
        $s = DB::table('societies')->where('id', $sid)->first();
        $get = fn (string $col) => $s && isset($s->{$col}) && trim((string) $s->{$col}) !== '' ? trim((string) $s->{$col}) : null;

        $vehiclesInside = [];
        if (Schema::hasTable('gate_visitors')) {
            $vehiclesInside = GateVisitor::where('society_id', $sid)->where('member_id', $m->id)->where('status', 'inside')
                ->whereNotNull('vehicle_no')->where('vehicle_no', '<>', '')->orderByDesc('in_at')->limit(20)
                ->get(['visitor_name', 'vehicle_no', 'in_at'])
                ->map(fn ($v) => ['visitor_name' => $v->visitor_name, 'vehicle_no' => $v->vehicle_no,
                    'in_at' => \App\Services\Gate\GateFormat::time($v->in_at)])->values();
        }
        $guardsOnDuty = 0;
        if (Schema::hasTable('gate_attendance')) {
            $guardsOnDuty = DB::table('gate_attendance')->where('society_id', $sid)->where('person_type', 'guard')->whereNull('out_at')->count();
        }

        // Society bank account(s) to pay dues by NEFT / cheque (as printed on the bill)
        $banks = [];
        if (Schema::hasTable('society_banks')) {
            $banks = DB::table('society_banks as b')->leftJoin('society_ledger_heads as h', 'h.id', '=', 'b.bank_ledger_head_id')
                ->where('b.society_id', $sid)->whereNotNull('b.account_no')->where('b.account_no', '<>', '')
                ->orderBy('b.id')->limit(3)
                ->get(array_merge(['h.title as bank', 'b.branch', 'b.account_no'], \App\Models\SocietyBank::hasIfsc() ? ['b.ifsc_code'] : []))
                ->map(fn ($b) => ['bank' => trim((string) $b->bank), 'branch' => trim((string) $b->branch), 'account_no' => trim((string) $b->account_no),
                    'ifsc' => trim((string) ($b->ifsc_code ?? ''))])->values();
        }

        return response()->json([
            'banks' => $banks,
            'society' => [
                'name' => $get('society_name') ?? '',
                'registration_no' => $get('registration_no'),
                'registration_date' => $get('registration_date'),
                'address' => $get('address'),
                'phone' => $get('telephone_no'),
                'email' => $get('email_id'),
                'website' => $get('url'),
                'contact_person' => $get('authorised_person'),
                'gstin' => $get('gstin_no'),
            ],
            'guards_on_duty' => $guardsOnDuty,
            'parking' => [
                'flat' => trim(((string) $m->flat_no)),
                'parking_no' => ($p = trim((string) $m->member_parking_no)) !== '' && $p !== '0' ? $p : null,
                'visitor_vehicles_inside' => $vehiclesInside,
            ],
        ]);
    }
}
