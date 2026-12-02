<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppComplaint;
use App\Models\AppNotice;
use App\Models\GateAttendance;
use App\Models\GateStaff;
use App\Models\GateVisitor;
use App\Models\Member;
use App\Models\SocietyGuard;
use App\Services\Gate\GateFormat;
use App\Services\Gate\VisitorPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Society admin app (token kind "admin" = the society's website login): today's gate summary,
 * visitor register, attendance register, guards, and the members' complaints. Read-mostly;
 * the only change it makes is a complaint's status / reply. Accounting stays on the website.
 */
class AdminController extends Controller
{
    private function sid(Request $r): int
    {
        return (int) $r->attributes->get('appSocietyId');
    }

    /** GET /api/v1/admin/dashboard */
    public function dashboard(Request $r)
    {
        $sid = $this->sid($r);
        [$from, $to] = GateFormat::dayRange();
        $today = GateFormat::today();

        return response()->json([
            'society_name' => (string) (DB::table('societies')->where('id', $sid)->value('society_name') ?? ''),
            'username' => $r->user()->username,
            'flats' => Member::where('society_id', $sid)->where('status', 1)->count(),
            'visitors' => [
                'today' => GateVisitor::where('society_id', $sid)->whereBetween('created_at', [$from, $to])->count(),
                'inside' => GateVisitor::where('society_id', $sid)->where('status', 'inside')->count(),
                'waiting' => GateVisitor::where('society_id', $sid)->where('status', 'waiting')->count(),
            ],
            'guards' => [
                'total' => SocietyGuard::where('society_id', $sid)->where('status', 1)->count(),
                'on_duty' => GateAttendance::where('society_id', $sid)->where('person_type', 'guard')->whereNull('out_at')->count(),
            ],
            'staff' => [
                'total' => GateStaff::where('society_id', $sid)->where('status', 1)->count(),
                'present_today' => GateAttendance::where('society_id', $sid)->where('person_type', 'staff')->where('att_date', $today)
                    ->distinct()->count('person_id'),
            ],
            'complaints_open' => AppComplaint::where('society_id', $sid)->whereIn('status', ['Open', 'In Progress'])->count(),
            'notices_active' => AppNotice::visible($sid)->count(),
        ]);
    }

    /** GET /api/v1/admin/visitors?date=2026-11-29&page=1 - 30 per page. */
    public function visitors(Request $r)
    {
        $sid = $this->sid($r);
        [$from, $to] = GateFormat::dayRange($r->query('date'));
        $per = 30;
        $page = max(1, (int) $r->query('page', 1));
        $q = GateVisitor::where('society_id', $sid)
            ->where(fn ($w) => $w->whereBetween('created_at', [$from, $to])->orWhereBetween('in_at', [$from, $to]));
        $total = (clone $q)->count();
        $list = $q->orderByDesc('id')->skip(($page - 1) * $per)->take($per)->get();

        return response()->json(['date' => $from->copy()->setTimezone(GateFormat::TZ)->toDateString(), 'data' => GateFormat::visitors($list),
            'page' => $page, 'per_page' => $per, 'total' => $total, 'has_more' => $page * $per < $total]);
    }

    /** GET /api/v1/admin/visitors/{id}/photo - this society's visitor photo. */
    public function visitorPhoto(Request $r, int $id)
    {
        return VisitorPhoto::response(GateVisitor::where('society_id', $this->sid($r))->where('id', $id)->first(),
            $r->query('size') === 'thumb', 'admin', $this->sid($r), $r->ip());
    }

    /** GET /api/v1/admin/photo-settings - retention days + app photo size for this society. */
    public function photoSettings(Request $r)
    {
        $s = VisitorPhoto::settings($this->sid($r));

        return response()->json(['approved_days' => $s['approved_days'], 'rejected_days' => $s['rejected_days'], 'target_kb' => $s['target_kb']]);
    }

    /** POST /api/v1/admin/photo-settings {approved_days 1-365, rejected_days 1-365, target_kb 60-500} */
    public function savePhotoSettings(Request $r)
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('gate_photo_settings')) {
            return response()->json(['message' => 'Visitor photos are not set up on the server yet.'], 503);
        }
        $d = $r->validate(['approved_days' => 'required|integer|min:1|max:365', 'rejected_days' => 'required|integer|min:1|max:365', 'target_kb' => 'required|integer|min:60|max:500']);
        \Illuminate\Support\Facades\DB::table('gate_photo_settings')->updateOrInsert(['society_id' => $this->sid($r)],
            ['approved_days' => $d['approved_days'], 'rejected_days' => $d['rejected_days'], 'max_kb' => $d['target_kb'], 'updated_at' => now()]);

        return $this->photoSettings($r);
    }

    /** POST /api/v1/admin/visitors/{id}/photo/delete - the society admin removes a visitor photo. */
    public function deleteVisitorPhoto(Request $r, int $id)
    {
        $v = GateVisitor::where('society_id', $this->sid($r))->where('id', $id)->first();
        if (!$v) {
            return response()->json(['message' => 'Visitor not found.'], 404);
        }
        $p = VisitorPhoto::enabled() ? \App\Models\GateVisitorPhoto::where('visitor_id', $v->id)->where('status', 'active')->first() : null;
        if ($p) {
            VisitorPhoto::delete($p, 'admin');
        }

        return response()->json(GateFormat::visitors([$v->fresh()])[0]);
    }

    /** GET /api/v1/admin/attendance?date=2026-11-29&type=staff|guard */
    public function attendance(Request $r)
    {
        $sid = $this->sid($r);
        $type = $r->query('type') === 'guard' ? 'guard' : 'staff';
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('date')) ? $r->query('date') : GateFormat::today();
        $rows = GateAttendance::where('society_id', $sid)->where('person_type', $type)->where('att_date', $date)->orderBy('in_at')->get();

        if ($type === 'guard') {
            $people = SocietyGuard::where('society_id', $sid)->whereIn('id', $rows->pluck('person_id')->all())->get()->keyBy('id');
            $data = $rows->map(fn ($a) => GateFormat::attendance($a, $people[$a->person_id]->name ?? 'Guard', $people[$a->person_id]->shift ?? ''));
        } else {
            $people = GateStaff::where('society_id', $sid)->whereIn('id', $rows->pluck('person_id')->all())->get()->keyBy('id');
            $flats = GateFormat::flats($people->pluck('member_id')->all());
            $data = $rows->map(function ($a) use ($people, $flats) {
                $p = $people[$a->person_id] ?? null;
                $extra = $p ? trim($p->staff_type . ($p->member_id ? ' · ' . ($flats[(int) $p->member_id]['flat'] ?? '') : '')) : '';

                return GateFormat::attendance($a, $p->name ?? 'Staff', $extra);
            });
        }

        return response()->json(['date' => $date, 'type' => $type, 'data' => $data->values()]);
    }

    /** GET /api/v1/admin/guards */
    public function guards(Request $r)
    {
        $sid = $this->sid($r);
        $onDuty = GateAttendance::where('society_id', $sid)->where('person_type', 'guard')->whereNull('out_at')->pluck('person_id')->flip();
        $list = SocietyGuard::where('society_id', $sid)->orderByDesc('status')->orderBy('name')->get();

        return response()->json(['data' => $list->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'mobile' => $g->mobile, 'username' => $g->username,
            'shift' => $g->shift, 'active' => (int) $g->status === 1, 'on_duty' => isset($onDuty[$g->id])])->values()]);
    }

    /** GET /api/v1/admin/complaints?status=open|all */
    public function complaints(Request $r)
    {
        $sid = $this->sid($r);
        $q = AppComplaint::where('society_id', $sid);
        if ($r->query('status', 'open') === 'open') {
            $q->whereIn('status', ['Open', 'In Progress']);
        }
        $page = $q->orderByDesc('id')->paginate(20);
        $flats = GateFormat::flats(collect($page->items())->pluck('member_id')->all());

        return response()->json([
            'data' => collect($page->items())->map(fn ($c) => ComplaintController::row($c) + [
                'flat' => $flats[(int) $c->member_id]['flat'] ?? '',
                'member_name' => $flats[(int) $c->member_id]['member_name'] ?? '',
            ])->values(),
            'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
            'statuses' => AppComplaint::STATUSES,
        ]);
    }

    /** POST /api/v1/admin/complaints/{id} {status, resolution} */
    public function updateComplaint(Request $r, int $id)
    {
        $c = AppComplaint::where('society_id', $this->sid($r))->where('id', $id)->first();
        if (!$c) {
            return response()->json(['message' => 'Complaint not found'], 404);
        }
        $data = $r->validate([
            'status' => ['required', Rule::in(AppComplaint::STATUSES)],
            'resolution' => ['nullable', 'string', 'max:2000'],
        ]);
        $c->update([
            'status' => $data['status'],
            'resolution' => $data['resolution'] ?? $c->resolution,
            'resolved_at' => in_array($data['status'], ['Resolved', 'Closed'], true) ? ($c->resolved_at ?? now()) : null,
        ]);

        return response()->json(ComplaintController::row($c));
    }
}
