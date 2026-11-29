<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppComplaint;
use App\Models\AppNotice;
use App\Models\Member;
use App\Models\MemberBillSummary;
use App\Models\MemberPayment;
use App\Services\MemberApp\MemberContext;
use App\Services\MemberApp\MemberStatement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberController extends Controller
{
    /** GET /api/v1/me - the login and every flat linked to it. */
    public function me(Request $request)
    {
        $user = $request->user();
        $current = $request->attributes->get('appMember');

        $flats = Member::where('user_id', $user->id)->where('status', 1)->orderBy('id')->get()->map(fn (Member $m) => $this->flat($m));

        return response()->json([
            'user' => ['id' => $user->id, 'username' => $user->username, 'name' => $user->full_name ?: ($user->name ?: $current->member_name),
                'email' => $user->email ?: $current->member_email, 'mobile' => $user->mobile ?: $current->member_phone],
            'current_member_id' => $current->id,
            'flats' => $flats,
        ]);
    }

    /** GET /api/v1/dashboard - what the home screen shows. */
    public function dashboard(Request $request)
    {
        /** @var Member $m */
        $m = $request->attributes->get('appMember');
        $sid = (int) $m->society_id;

        $statement = (new MemberStatement($m, MemberContext::currentFinancialYearId($sid)))->build();

        $lastBill = MemberBillSummary::where('society_id', $sid)->where('member_id', $m->id)
            ->where('member_transfer', $m->member_transfer)->orderByDesc('bill_generated_date')->orderByDesc('id')->first();
        $lastReceipt = MemberPayment::where('society_id', $sid)->where('member_id', $m->id)
            ->where('member_transfer', $m->member_transfer)->orderByDesc('payment_date')->orderByDesc('id')->first();

        return response()->json([
            'flat' => $this->flat($m),
            'outstanding' => $statement['closing_balance'],
            'last_bill' => $lastBill ? BillController::summary($lastBill) : null,
            'last_receipt' => $lastReceipt ? ReceiptController::row($lastReceipt) : null,
            'notices' => AppNotice::visible($sid)->orderByDesc('is_pinned')->orderByDesc('published_at')->limit(3)->get()
                ->map(fn ($n) => NoticeController::row($n)),
            'open_complaints' => AppComplaint::where('member_id', $m->id)->whereIn('status', ['Open', 'In Progress'])->count(),
            // visitors waiting at the gate for this flat's answer (0 until the gate tables exist)
            'waiting_visitors' => \Illuminate\Support\Facades\Schema::hasTable('gate_visitors')
                ? \App\Models\GateVisitor::where('society_id', $sid)->where('member_id', $m->id)->where('status', 'waiting')->count()
                : 0,
        ]);
    }

    private function flat(Member $m): array
    {
        $society = DB::table('societies')->where('id', $m->society_id)->first(['society_name', 'address']);
        $wing = $m->wing_id ? DB::table('wings')->where('id', $m->wing_id)->value('wing_name') : null;
        $building = $m->building_id ? DB::table('buildings')->where('id', $m->building_id)->value('building_name') : null;

        return [
            'member_id' => $m->id,
            'society_id' => (int) $m->society_id,
            'society_name' => $society->society_name ?? '',
            'society_address' => $society->address ?? '',
            'building' => $building,
            'wing' => $wing,
            'flat_no' => (string) $m->flat_no,
            'member_name' => trim(($m->member_prefix ? $m->member_prefix . ' ' : '') . $m->member_name),
            'joint_member_name' => $m->joint_member_name,
            'area' => $m->area,
            'parking_no' => $m->member_parking_no,
        ];
    }
}
