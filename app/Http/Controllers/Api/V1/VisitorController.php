<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GateStaff;
use App\Models\GateVisitor;
use App\Services\Gate\GateFormat;
use App\Services\Gate\VisitorPhoto;
use Illuminate\Http\Request;

/** Member side of the gate: see this flat's visitors and allow / deny the ones waiting at the gate. */
class VisitorController extends Controller
{
    /** GET /api/v1/visitors - this flat's visitors (waiting first, then the last 30 days). */
    public function index(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $list = GateVisitor::where('society_id', $m->society_id)->where('member_id', $m->id)
            ->where(fn ($w) => $w->whereIn('status', ['waiting', 'allowed', 'inside'])->orWhere('created_at', '>=', now()->subDays(30)))
            ->orderByRaw("FIELD(status, 'waiting', 'allowed', 'inside', 'out', 'denied', 'cancelled')")->orderByDesc('id')->limit(100)->get();

        return response()->json([
            'data' => GateFormat::visitors($list),
            'waiting' => $list->where('status', 'waiting')->count(),
        ]);
    }

    private function decide(Request $request, int $id, string $status)
    {
        $m = $request->attributes->get('appMember');
        $v = GateVisitor::where('society_id', $m->society_id)->where('member_id', $m->id)->where('id', $id)->first();
        if (!$v) {
            return response()->json(['message' => 'Visitor not found'], 404);
        }
        if ($v->status !== 'waiting') {
            return response()->json(['message' => 'This visitor was already handled at the gate.'], 409);
        }
        $v->update(['status' => $status, 'approved_by' => $status === 'allowed' ? 'member' : null,
            'decided_by_user_id' => $request->user()->id, 'decided_at' => now()]);

        return response()->json(GateFormat::visitors([$v])[0]);
    }

    /** POST /api/v1/visitors/{id}/allow */
    public function allow(Request $request, int $id)
    {
        return $this->decide($request, $id, 'allowed');
    }

    /** POST /api/v1/visitors/{id}/deny */
    public function deny(Request $request, int $id)
    {
        return $this->decide($request, $id, 'denied');
    }

    /** GET /api/v1/visitors/{id}/photo - photo of a visitor to THIS flat only. */
    public function photo(Request $request, int $id)
    {
        $m = $request->attributes->get('appMember');

        return VisitorPhoto::response(GateVisitor::where('society_id', $m->society_id)->where('member_id', $m->id)->where('id', $id)->first());
    }

    /** GET /api/v1/my-staff - daily help registered for this flat (attendance is marked by the guard). */
    public function myStaff(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $staff = GateStaff::where('society_id', $m->society_id)->where('member_id', $m->id)->where('status', 1)->orderBy('name')->get();
        $today = \App\Models\GateAttendance::where('society_id', $m->society_id)->where('person_type', 'staff')
            ->whereIn('person_id', $staff->pluck('id')->all())->where('att_date', GateFormat::today())->orderBy('id')->get()->keyBy('person_id');
        $flats = GateFormat::flats([$m->id]);

        return response()->json(['data' => $staff->map(fn ($s) => GateFormat::staff($s, $today[$s->id] ?? null, $flats))->values()]);
    }
}
