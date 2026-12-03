<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GateAttendance;
use App\Models\GateStaff;
use App\Models\GateVisitor;
use App\Models\Member;
use App\Models\SocietyGuard;
use App\Services\Gate\GateFormat;
use App\Services\Gate\GateSettings;
use App\Services\Gate\Parking;
use App\Services\Gate\VisitorAlerts;
use App\Services\Gate\VisitorHistory;
use App\Services\Gate\VisitorPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Security guard app (token kind "guard"): visitor entry with in / out time, daily-help and staff
 * attendance, and the guard's own duty check-in / check-out. Everything is scoped to the guard's society.
 */
class GuardController extends Controller
{
    private function sid(Request $r): int
    {
        return (int) $r->attributes->get('appSocietyId');
    }

    private function guard(Request $r): SocietyGuard
    {
        return $r->attributes->get('appGuard');
    }

    private function openDuty(Request $r): ?GateAttendance
    {
        return GateAttendance::where('society_id', $this->sid($r))->where('person_type', 'guard')
            ->where('person_id', $this->guard($r)->id)->whereNull('out_at')->orderByDesc('id')->first();
    }

    /** GET /api/v1/guard/dashboard */
    public function dashboard(Request $r)
    {
        $sid = $this->sid($r);
        [$from, $to] = GateFormat::dayRange();
        $duty = $this->openDuty($r);
        $staffInside = GateAttendance::where('society_id', $sid)->where('person_type', 'staff')
            ->where('att_date', GateFormat::today())->whereNull('out_at')->count();

        return response()->json([
            'guard' => ['id' => $this->guard($r)->id, 'name' => $this->guard($r)->name, 'shift' => $this->guard($r)->shift],
            'society_name' => (string) (DB::table('societies')->where('id', $sid)->value('society_name') ?? ''),
            'on_duty' => $duty !== null,
            'duty_in_at' => GateFormat::time($duty?->in_at),
            'counts' => [
                'waiting' => GateVisitor::where('society_id', $sid)->where('status', 'waiting')->count(),
                'allowed' => GateVisitor::where('society_id', $sid)->forGateToday()->where('status', 'allowed')->count(),
                'inside' => GateVisitor::where('society_id', $sid)->where('status', 'inside')->count(),
                'today' => GateVisitor::where('society_id', $sid)->whereBetween('created_at', [$from, $to])->count(),
                'staff_inside' => $staffInside,
            ],
        ]);
    }

    /** GET /api/v1/guard/flats?q=1204 - flats of this society to pick for a visitor. */
    public function flats(Request $r)
    {
        $sid = $this->sid($r);
        $q = trim((string) $r->query('q', ''));
        $query = Member::where('society_id', $sid)->where('status', 1);
        if ($q !== '') {
            $wingIds = DB::table('wings')->where('society_id', $sid)->where('wing_name', 'like', '%' . $q . '%')->pluck('id')->all();
            $query->where(function ($w) use ($q, $wingIds) {
                $w->where('flat_no', 'like', '%' . $q . '%')->orWhere('member_name', 'like', '%' . $q . '%');
                if ($wingIds) {
                    $w->orWhereIn('wing_id', $wingIds);
                }
            });
        }
        $ids = $query->orderBy('flat_no')->limit(40)->pluck('id')->all();
        $flats = GateFormat::flats($ids);

        return response()->json(['data' => collect($ids)->map(fn ($id) => ['member_id' => (int) $id] + ($flats[(int) $id] ?? ['flat' => '', 'member_name' => '']))->values()]);
    }

    /** GET /api/v1/guard/visitors?view=active|today */
    public function visitors(Request $r)
    {
        $sid = $this->sid($r);
        $q = GateVisitor::where('society_id', $sid)->forGateToday();
        if ($r->query('view') === 'today') {
            [$from, $to] = GateFormat::dayRange();
            $q->where(fn ($w) => $w->whereBetween('created_at', [$from, $to])->orWhere('status', 'inside'));
        } else {
            $q->whereIn('status', ['waiting', 'allowed', 'inside']);
        }
        $list = $q->orderByRaw("FIELD(status, 'waiting', 'allowed', 'inside', 'out', 'denied', 'cancelled')")->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => GateFormat::visitors($list)]);
    }

    /** POST /api/v1/guard/visitors {member_id, visitor_name, mobile, purpose, vehicle_no, people, allowed_by_call, photo?}
     *  JSON, or multipart/form-data when the guard took the visitor's live photo (field "photo"). */
    public function storeVisitor(Request $r)
    {
        $sid = $this->sid($r);
        $photoRules = VisitorPhoto::enabled() ? ['photo' => VisitorPhoto::rules(false)] : [];
        $data = $r->validate($photoRules + [
            'member_id' => ['required', 'integer'],
            'visitor_name' => ['required', 'string', 'max:100'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'purpose' => ['required', Rule::in(GateVisitor::PURPOSES)],
            'vehicle_no' => ['nullable', 'string', 'max:20'],
            'people' => ['nullable', 'integer', 'min:1', 'max:50'],
            'allowed_by_call' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:40'],
            'parking_type' => ['nullable', Rule::in(GateVisitor::PARKING_TYPES)],
            'parking_slot_id' => ['nullable', 'integer'],
        ]);
        $parking = $data['parking_type'] ?? 'none';
        if ($parking !== 'none' && trim((string) ($data['vehicle_no'] ?? '')) === '') {
            return response()->json(['message' => 'Please enter the vehicle number for parking.', 'errors' => ['vehicle_no' => ['Vehicle number is needed for parking.']]], 422);
        }
        $settings = GateSettings::for($sid);
        if (($data['allowed_by_call'] ?? false) && !$settings['allow_guard_call']) {
            return response()->json(['message' => 'Approval by phone call is switched off by the society admin. Please send it to the owner and wait.'], 403);
        }
        $flatOk = Member::where('id', $data['member_id'])->where('society_id', $sid)->where('status', 1)->exists();
        if (!$flatOk) {
            return response()->json(['message' => 'Please choose a flat of this society.'], 422);
        }
        $photo = VisitorPhoto::enabled() ? $r->file('photo') : null;
        if ($photo && ($err = VisitorPhoto::problem($photo))) {
            return response()->json(['message' => $err, 'errors' => ['photo' => [$err]]], 422);
        }
        $byCall = (bool) ($data['allowed_by_call'] ?? false);
        $v = GateVisitor::create([
            'society_id' => $sid,
            'member_id' => (int) $data['member_id'],
            'visitor_name' => $data['visitor_name'],
            'mobile' => $data['mobile'] ?? null,
            'purpose' => $data['purpose'],
            'vehicle_no' => isset($data['vehicle_no']) ? strtoupper($data['vehicle_no']) : null,
            'people' => (int) ($data['people'] ?? 1),
            'note' => $data['note'] ?? null,
            'status' => $byCall ? 'allowed' : 'waiting',
            'approved_by' => $byCall ? 'guard' : null,
            'decided_at' => $byCall ? now() : null,
            'created_by_guard_id' => $this->guard($r)->id,
        ]);
        $extra = [];
        if (GateVisitor::hasVms()) {
            $v->forceFill([
                'visit_no' => 'V' . now(GateFormat::TZ)->format('ymd') . '-' . str_pad((string) $v->id, 6, '0', STR_PAD_LEFT),
                'gate_id' => $this->guard($r)->gate_id ?? null,
                'company' => isset($data['company']) && trim($data['company']) !== '' ? trim($data['company']) : null,
                'parking_type' => $parking,
                'approval_due_at' => $byCall ? null : now()->addMinutes($settings['approval_timeout_min']),
                'decided_via' => $byCall ? 'guard_call' : null,
            ])->save();
            if ($parking !== 'none' && Parking::enabled()) {
                $slot = Parking::reserve($v, $parking, isset($data['parking_slot_id']) ? (int) $data['parking_slot_id'] : null, $this->guard($r)->id);
                if (!$slot) {
                    $extra['parking_message'] = isset($data['parking_slot_id']) ? 'That parking slot was just taken. NO PARKING reserved - choose another slot.' : 'NO PARKING AVAILABLE';
                }
            }
        }
        if ($photo) {
            try {
                VisitorPhoto::store($photo, $v, $this->guard($r)->id);
            } catch (\Throwable $e) {
                report($e);
                $extra['photo_error'] = 'Visitor saved, but the photo could not be saved. Please take it again from the visitor card.';
            }
        }

        $v = $v->fresh();
        VisitorAlerts::ownerRing($v);   // ring the flat's phones (photo + Approve / Deny), after this answer is sent

        return response()->json(GateFormat::visitors([$v])[0] + $extra, 201);
    }

    /** POST /api/v1/guard/visitors/{id}/photo (multipart "photo") - take / retake the live photo of an active visitor. */
    public function uploadPhoto(Request $r, int $id)
    {
        if (!VisitorPhoto::enabled()) {
            return response()->json(['message' => 'Visitor photos are not set up on the server yet.'], 503);
        }
        $v = $this->findVisitor($r, $id);
        if (!$v) {
            return response()->json(['message' => 'Visitor not found.'], 404);
        }
        if (!in_array($v->status, ['waiting', 'allowed', 'inside'], true)) {
            return response()->json(['message' => 'A photo can be taken only while the visitor is at the gate or inside.'], 409);
        }
        $r->validate(['photo' => VisitorPhoto::rules(true)]);
        if ($err = VisitorPhoto::problem($r->file('photo'))) {
            return response()->json(['message' => $err, 'errors' => ['photo' => [$err]]], 422);
        }
        VisitorPhoto::store($r->file('photo'), $v, $this->guard($r)->id);

        return response()->json(GateFormat::visitors([$v->fresh()])[0]);
    }

    /** GET /api/v1/guard/visitors/{id}/photo[?size=thumb] - the picture (this society's visitors only). */
    public function photo(Request $r, int $id)
    {
        return VisitorPhoto::response($this->findVisitor($r, $id), $r->query('size') === 'thumb', 'guard', $this->guard($r)->id, $r->ip());
    }

    /** GET /api/v1/guard/photo-config - how much the app should compress the photo (society-wise). */
    public function photoConfig(Request $r)
    {
        $s = VisitorPhoto::settings($this->sid($r));

        return response()->json(['enabled' => VisitorPhoto::enabled(), 'target_kb' => $s['target_kb'], 'max_side' => min(1280, $s['max_side'])]);
    }

    /** GET /api/v1/guard/visitor-lookup?mobile=98... - a returning visitor: name / purpose of the last visit to THIS society. */
    public function visitorLookup(Request $r)
    {
        $digits = substr(preg_replace('/\D/', '', (string) $r->query('mobile', '')), -10);
        if (strlen($digits) < 10) {
            return response()->json(['found' => false]);
        }
        $q = GateVisitor::where('society_id', $this->sid($r))->where('mobile', 'like', '%' . substr($digits, -4))->orderByDesc('id')->limit(50)->get(['id', 'visitor_name', 'mobile', 'purpose', 'created_at']);
        $hits = $q->filter(fn ($v) => substr(preg_replace('/\D/', '', (string) $v->mobile), -10) === $digits)->values();
        if ($hits->isEmpty()) {
            return response()->json(['found' => false]);
        }

        return response()->json(['found' => true, 'visitor_name' => $hits[0]->visitor_name, 'purpose' => $hits[0]->purpose,
            'visits' => $hits->count(), 'last_at' => GateFormat::time($hits[0]->created_at)]);
    }

    /** POST /api/v1/guard/pass-check {code} - a guest shows the member's 6-digit gate pass; returns that visitor (allowed). */
    public function passCheck(Request $r)
    {
        $data = $r->validate(['code' => ['required', 'string', 'max:8']]);
        $code = preg_replace('/\D/', '', $data['code']);
        if (!GateVisitor::hasPasses() || strlen($code) !== 6) {
            return response()->json(['message' => 'Please enter the 6-digit pass code.'], 422);
        }
        $v = GateVisitor::where('society_id', $this->sid($r))->where('pass_code', $code)->orderByDesc('id')->first();
        if (!$v) {
            return response()->json(['message' => 'No gate pass with this code.'], 404);
        }
        $today = GateFormat::today();
        $day = $v->valid_on ? $v->valid_on->format('Y-m-d') : null;
        if ($v->status === 'cancelled') {
            return response()->json(['message' => 'This pass was cancelled by the member.'], 409);
        }
        if (in_array($v->status, ['inside', 'out'], true)) {
            return response()->json(['message' => 'This pass was already used.'] + GateFormat::visitors([$v])[0], 409);
        }
        if ($day !== null && $day !== $today) {
            return response()->json(['message' => 'This pass is for ' . date('d M Y', strtotime($day)) . ', not today.'], 409);
        }

        return response()->json(GateFormat::visitors([$v])[0]);
    }

    private function findVisitor(Request $r, int $id): ?GateVisitor
    {
        return GateVisitor::where('society_id', $this->sid($r))->where('id', $id)->first();
    }

    /** POST /api/v1/guard/visitors/{id}/allow-by-call - the member agreed on a phone call. */
    public function allowByCall(Request $r, int $id)
    {
        if (!GateSettings::for($this->sid($r))['allow_guard_call']) {
            return response()->json(['message' => 'Approval by phone call is switched off by the society admin. Please wait for the owner.'], 403);
        }
        $v = $this->findVisitor($r, $id);
        if (!$v || $v->status !== 'waiting') {
            return response()->json(['message' => 'This visitor is no longer waiting.'], 409);
        }
        $n = GateVisitor::where('id', $v->id)->where('status', 'waiting')
            ->update(['status' => 'allowed', 'approved_by' => 'guard', 'decided_at' => now()] + (GateVisitor::hasVms() ? ['decided_via' => 'guard_call'] : []));
        if ($n !== 1) {
            return response()->json(['message' => 'The owner already answered.'] + GateFormat::visitors([$v->fresh()])[0], 409);
        }
        $v = $v->fresh();
        VisitorAlerts::ownerCancel($v);   // stop the ring on the owner's phones

        return response()->json(GateFormat::visitors([$v])[0]);
    }

    /** POST /api/v1/guard/visitors/{id}/in - entry time. */
    public function markIn(Request $r, int $id)
    {
        $v = $this->findVisitor($r, $id);
        if (!$v || $v->status !== 'allowed') {
            return response()->json(['message' => $v && $v->status === 'waiting' ? 'The member has not allowed this visitor yet.' : 'This visitor cannot be let in now.'], 409);
        }
        $v->update(['status' => 'inside', 'in_at' => now(), 'in_guard_id' => $this->guard($r)->id]);
        Parking::occupy($v);

        return response()->json(GateFormat::visitors([$v])[0]);
    }

    /** POST /api/v1/guard/visitors/{id}/out - exit time. */
    public function markOut(Request $r, int $id)
    {
        $v = $this->findVisitor($r, $id);
        if (!$v || $v->status !== 'inside') {
            return response()->json(['message' => 'This visitor is not inside.'], 409);
        }
        $v->update(['status' => 'out', 'out_at' => now(), 'out_guard_id' => $this->guard($r)->id]);
        Parking::release($v, 'out', $this->guard($r)->id);   // slot free again automatically

        return response()->json(GateFormat::visitors([$v])[0]);
    }

    /** POST /api/v1/guard/visitors/{id}/cancel - visitor left before entering. */
    public function cancel(Request $r, int $id)
    {
        $v = $this->findVisitor($r, $id);
        if (!$v || !in_array($v->status, ['waiting', 'allowed'], true)) {
            return response()->json(['message' => 'This visitor cannot be cancelled now.'], 409);
        }
        $wasWaiting = $v->status === 'waiting';
        $v->update(['status' => 'cancelled']);
        Parking::release($v, 'cancelled', $this->guard($r)->id);
        if ($wasWaiting) {
            VisitorAlerts::ownerCancel($v);
        }

        return response()->json(GateFormat::visitors([$v])[0]);
    }

    /** GET /api/v1/guard/visitors/history?tab=all|in|out|inside|pending&q=&from=&to=&flat_id=&category=&gate_id=&page= */
    public function history(Request $r)
    {
        return response()->json(VisitorHistory::response($r, $this->sid($r)));
    }

    /** GET /api/v1/guard/visitors/pending - waiting for the owner, with the answer deadline. */
    public function pending(Request $r)
    {
        $list = GateVisitor::where('society_id', $this->sid($r))->where('status', 'waiting')->forGateToday()->orderBy('id')->limit(100)->get();

        return response()->json(['data' => GateFormat::visitors($list), 'server_time' => GateFormat::time(now())]);
    }

    /** GET /api/v1/guard/parking?type=two_wheeler - free / used counts and free slots. */
    public function parking(Request $r)
    {
        $sid = $this->sid($r);
        $type = in_array($r->query('type'), Parking::TYPES, true) ? $r->query('type') : null;

        return response()->json(['summary' => Parking::summary($sid), 'free' => $type ? Parking::freeSlots($sid, $type) : []]);
    }

    /** GET /api/v1/guard/gate-settings - what the guard screen may offer (e.g. approval by phone call). */
    public function gateSettings(Request $r)
    {
        $s = GateSettings::for($this->sid($r));

        return response()->json(['allow_guard_call' => $s['allow_guard_call'], 'approval_timeout_min' => $s['approval_timeout_min'],
            'parking_enabled' => Parking::enabled() && array_sum(array_column(Parking::summary($this->sid($r)), 'total')) > 0]);
    }

    /** GET /api/v1/guard/staff - daily help and society staff with today's in / out. */
    public function staff(Request $r)
    {
        $sid = $this->sid($r);
        $staff = GateStaff::where('society_id', $sid)->where('status', 1)->orderBy('name')->get();
        $today = GateAttendance::where('society_id', $sid)->where('person_type', 'staff')->where('att_date', GateFormat::today())
            ->orderBy('id')->get()->keyBy('person_id');   // the latest row of the day wins
        $flats = GateFormat::flats($staff->pluck('member_id')->all());

        return response()->json(['data' => $staff->map(fn ($s) => GateFormat::staff($s, $today[$s->id] ?? null, $flats))->values()]);
    }

    /** POST /api/v1/guard/staff/{id}/in */
    public function staffIn(Request $r, int $id)
    {
        $sid = $this->sid($r);
        $s = GateStaff::where('society_id', $sid)->where('id', $id)->where('status', 1)->first();
        if (!$s) {
            return response()->json(['message' => 'Staff not found.'], 404);
        }
        $open = GateAttendance::where('society_id', $sid)->where('person_type', 'staff')->where('person_id', $s->id)
            ->where('att_date', GateFormat::today())->whereNull('out_at')->exists();
        if ($open) {
            return response()->json(['message' => $s->name . ' is already inside.'], 409);
        }
        $a = GateAttendance::create(['society_id' => $sid, 'person_type' => 'staff', 'person_id' => $s->id, 'att_date' => GateFormat::today(),
            'in_at' => now(), 'marked_by_guard_id' => $this->guard($r)->id]);

        return response()->json(GateFormat::staff($s, $a, GateFormat::flats([$s->member_id])));
    }

    /** POST /api/v1/guard/staff/{id}/out */
    public function staffOut(Request $r, int $id)
    {
        $sid = $this->sid($r);
        $s = GateStaff::where('society_id', $sid)->where('id', $id)->first();
        $a = $s ? GateAttendance::where('society_id', $sid)->where('person_type', 'staff')->where('person_id', $s->id)
            ->whereNull('out_at')->orderByDesc('id')->first() : null;
        if (!$a) {
            return response()->json(['message' => 'This person is not inside.'], 409);
        }
        $a->update(['out_at' => now()]);

        return response()->json(GateFormat::staff($s, $a, GateFormat::flats([$s->member_id])));
    }

    /** POST /api/v1/guard/duty/in - the guard's own check-in. */
    public function dutyIn(Request $r)
    {
        if ($this->openDuty($r)) {
            return response()->json(['message' => 'You are already on duty.'], 409);
        }
        $a = GateAttendance::create(['society_id' => $this->sid($r), 'person_type' => 'guard', 'person_id' => $this->guard($r)->id,
            'att_date' => GateFormat::today(), 'in_at' => now(), 'marked_by_guard_id' => $this->guard($r)->id]);

        return response()->json(['on_duty' => true, 'duty_in_at' => GateFormat::time($a->in_at)]);
    }

    /** POST /api/v1/guard/duty/out - the guard's own check-out. */
    public function dutyOut(Request $r)
    {
        $a = $this->openDuty($r);
        if (!$a) {
            return response()->json(['message' => 'You are not on duty.'], 409);
        }
        $a->update(['out_at' => now()]);

        return response()->json(['on_duty' => false, 'duty_in_at' => GateFormat::time($a->in_at), 'duty_out_at' => GateFormat::time($a->out_at)]);
    }

    /** GET /api/v1/guard/duty - this guard's last 30 days of duty. */
    public function dutyHistory(Request $r)
    {
        $rows = GateAttendance::where('society_id', $this->sid($r))->where('person_type', 'guard')->where('person_id', $this->guard($r)->id)
            ->orderByDesc('id')->limit(60)->get();

        return response()->json(['data' => $rows->map(fn ($a) => GateFormat::attendance($a, $this->guard($r)->name))->values()]);
    }
}
