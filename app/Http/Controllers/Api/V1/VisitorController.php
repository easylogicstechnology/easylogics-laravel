<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GateStaff;
use App\Models\GateVisitor;
use App\Services\Gate\GateFormat;
use App\Services\Gate\GateSettings;
use App\Services\Gate\Parking;
use App\Services\Gate\VisitorAlerts;
use App\Services\Gate\VisitorHistory;
use App\Services\Gate\VisitorPhoto;
use Illuminate\Http\Request;

/** Member side of the gate: see this flat's visitors and allow / deny the ones waiting at the gate. */
class VisitorController extends Controller
{
    /** GET /api/v1/visitors?page=1 - this flat's visitors (waiting first, then the last 30 days), 20 per page. */
    public function index(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $per = 20;
        $page = max(1, (int) $request->query('page', 1));
        $q = GateVisitor::where('society_id', $m->society_id)->where('member_id', $m->id)
            ->where(fn ($w) => $w->whereIn('status', ['waiting', 'allowed', 'inside'])->orWhere('created_at', '>=', now()->subDays(30)));
        $list = (clone $q)->orderByRaw("CASE status WHEN 'waiting' THEN 0 WHEN 'allowed' THEN 1 WHEN 'inside' THEN 2 WHEN 'out' THEN 3 WHEN 'denied' THEN 4 ELSE 5 END")
            ->orderByDesc('id')->skip(($page - 1) * $per)->take($per + 1)->get();
        $more = $list->count() > $per;

        return response()->json([
            'data' => GateFormat::visitors($list->take($per)),
            'waiting' => (clone $q)->where('status', 'waiting')->count(),
            'page' => $page,
            'per_page' => $per,
            'has_more' => $more,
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
            $msg = $v->status === 'expired' ? 'This request expired - the visitor was not let in. Ask the guard to send it again.' : 'This visitor was already handled at the gate.';

            return response()->json(['message' => $msg] + GateFormat::visitors([$v])[0], 409);
        }
        // first answer wins (another family member, a double tap or a late answer gets 409 - no duplicate)
        $n = GateVisitor::where('id', $v->id)->where('status', 'waiting')->update(['status' => $status, 'approved_by' => $status === 'allowed' ? 'member' : null,
            'decided_by_user_id' => $request->user()->id, 'decided_at' => now()] + (GateVisitor::hasVms() ? ['decided_via' => $request->input('via') === 'notification' ? 'notification' : 'app'] : []));
        if ($n !== 1) {
            return response()->json(['message' => 'This visitor was already handled.'] + GateFormat::visitors([$v->fresh()])[0], 409);
        }
        $v = $v->fresh();
        if ($status === 'denied' || $status === 'left_at_gate') {
            Parking::release($v, $status);
        } elseif ($request->has('parking_allowed') && !$request->boolean('parking_allowed')) {
            Parking::release($v, 'refused', null, 'refused');   // visitor allowed, parking refused by the owner
        }

        $v = $v->fresh();
        VisitorAlerts::guardAnswer($v);   // green / red / parcel on the guard's phone
        VisitorAlerts::ownerCancel($v);   // stop the ring on the family's other phones

        return response()->json(GateFormat::visitors([$v])[0]);
    }

    /** POST /api/v1/visitors/{id}/leave-at-gate - delivery: do not let the delivery person in, the guard keeps the parcel. */
    public function leaveAtGate(Request $request, int $id)
    {
        return $this->decide($request, $id, 'left_at_gate');
    }

    /** GET /api/v1/visitors/incoming - visitors waiting for this flat's answer (the app rings while it is open). */
    public function incoming(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $list = GateVisitor::where('society_id', $m->society_id)->where('member_id', $m->id)->where('status', 'waiting')
            ->where('created_at', '>=', now()->subDay())->orderBy('id')->limit(10)->get();

        return response()->json(['data' => GateFormat::visitors($list), 'server_time' => GateFormat::time(now()),
            'settings' => \Illuminate\Support\Arr::only(GateSettings::for((int) $m->society_id), ['sound', 'ring', 'vibrate', 'insistent', 'parking_needs_owner'])]);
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

    /** GET /api/v1/visitors/history?tab=all|in|out&q=&from=&to=&category=&page= - this flat only. */
    public function history(Request $request)
    {
        $m = $request->attributes->get('appMember');

        return response()->json(VisitorHistory::response($request, (int) $m->society_id, (int) $m->id));
    }

    /** GET /api/v1/visitors/{id} - one visitor of this flat (approval screen). */
    public function show(Request $request, int $id)
    {
        $m = $request->attributes->get('appMember');
        $v = GateVisitor::where('society_id', $m->society_id)->where('member_id', $m->id)->where('id', $id)->first();
        if (!$v) {
            return response()->json(['message' => 'Visitor not found'], 404);
        }

        return response()->json(GateFormat::visitors([$v])[0] + ['parking_needs_owner' => GateSettings::for((int) $m->society_id)['parking_needs_owner']]);
    }

    /** GET /api/v1/visitors/{id}/photo - photo of a visitor to THIS flat only. */
    public function photo(Request $request, int $id)
    {
        $m = $request->attributes->get('appMember');

        return VisitorPhoto::response(GateVisitor::where('society_id', $m->society_id)->where('member_id', $m->id)->where('id', $id)->first(),
            $request->query('size') === 'thumb', 'member', (int) $m->id, $request->ip());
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
