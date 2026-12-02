<?php

namespace App\Http\Controllers\Society;

use App\Http\Controllers\Controller;
use App\Models\GateAttendance;
use App\Models\GateStaff;
use App\Models\GateVisitor;
use App\Models\Member;
use App\Models\SocietyGuard;
use App\Models\User;
use App\Services\Gate\GateFormat;
use App\Services\Gate\VisitorPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/** Society login (website): security guard logins, daily help / staff list, visitor and attendance registers. */
class GateController extends Controller
{
    private function sid(): int
    {
        return (int) Auth::id();
    }

    // ------------------------------------------------------------------ guards

    public function guards()
    {
        $guards = SocietyGuard::where('society_id', $this->sid())->orderByDesc('status')->orderBy('name')->get();

        return view('society.gate.guards', ['guards' => $guards]);
    }

    public function storeGuard(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:190'],
            'username' => ['required', 'string', 'min:4', 'max:60', 'regex:/^[A-Za-z0-9_.@-]+$/'],
            'password' => ['required', 'string', 'min:6', 'max:60'],
            'shift' => ['nullable', 'string', 'max:30'],
        ], ['username.regex' => 'Username may use letters, numbers and _ . @ - only.']);

        // one username space for the whole app: a guard may not share a website login's username
        if (SocietyGuard::where('username', $data['username'])->exists() || User::where('username', $data['username'])->exists()) {
            return back()->withErrors(['username' => 'This username is already taken. Please choose another.'])->withInput($request->except('password'));
        }

        $data['email'] = strtolower(trim($data['email']));
        if (SocietyGuard::where('email', $data['email'])->exists()) {
            return back()->withErrors(['email' => 'This e-mail is already used by another guard.'])->withInput($request->except('password'));
        }

        SocietyGuard::create([
            'society_id' => $this->sid(),
            'name' => $data['name'],
            'mobile' => $data['mobile'] ?? null,
            'email' => $data['email'],
            'username' => $data['username'],
            'password' => Hash::make($data['password']),
            'shift' => $data['shift'] ?? null,
            'status' => 1,
        ]);

        return back()->with('success', 'Security guard login created. The guard logs in to the app with this e-mail (a code is sent to it).');
    }

    public function setGuardEmail(Request $request, int $id)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        $email = strtolower(trim($data['email']));
        $g = SocietyGuard::where('society_id', $this->sid())->where('id', $id)->firstOrFail();
        if (SocietyGuard::where('email', $email)->where('id', '<>', $g->id)->exists()) {
            return back()->withErrors(['email' => 'This e-mail is already used by another guard.']);
        }
        $g->update(['email' => $email]);

        return back()->with('success', 'E-mail saved for ' . $g->name . '.');
    }

    public function toggleGuard(int $id)
    {
        $g = SocietyGuard::where('society_id', $this->sid())->where('id', $id)->firstOrFail();
        $g->update(['status' => (int) $g->status === 1 ? 0 : 1]);
        if ((int) $g->status === 0) {
            \App\Models\AppApiToken::where('guard_id', $g->id)->delete();   // logged out of the app at once
        }

        return back()->with('success', (int) $g->status === 1 ? 'Guard login switched on.' : 'Guard login switched off.');
    }

    public function resetGuardPassword(Request $request, int $id)
    {
        $data = $request->validate(['password' => ['required', 'string', 'min:6', 'max:60']]);
        $g = SocietyGuard::where('society_id', $this->sid())->where('id', $id)->firstOrFail();
        $g->update(['password' => Hash::make($data['password'])]);
        \App\Models\AppApiToken::where('guard_id', $g->id)->delete();

        return back()->with('success', 'Password changed for ' . $g->name . '. The guard must log in again.');
    }

    // ------------------------------------------------------------------ staff / daily help

    public function staff()
    {
        $sid = $this->sid();
        $staff = GateStaff::where('society_id', $sid)->where('status', 1)->orderBy('name')->get();
        $memberIds = Member::where('society_id', $sid)->where('status', 1)->orderBy('flat_no')->pluck('id')->all();

        return view('society.gate.staff', [
            'staff' => $staff,
            'flats' => GateFormat::flats(array_merge($memberIds, $staff->pluck('member_id')->filter()->all())),
            'flatIds' => $memberIds,
            'types' => GateStaff::TYPES,
        ]);
    }

    public function storeStaff(Request $request)
    {
        $sid = $this->sid();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'staff_type' => ['required', Rule::in(GateStaff::TYPES)],
            'member_id' => ['nullable', 'integer'],
        ]);
        if (!empty($data['member_id']) && !Member::where('id', $data['member_id'])->where('society_id', $sid)->exists()) {
            return back()->withErrors(['member_id' => 'Please choose a flat of this society.'])->withInput();
        }
        GateStaff::create($data + ['society_id' => $sid, 'status' => 1]);

        return back()->with('success', 'Added. The guard can now mark this person in and out.');
    }

    public function removeStaff(int $id)
    {
        GateStaff::where('society_id', $this->sid())->where('id', $id)->update(['status' => 0]);

        return back()->with('success', 'Removed from the gate list (past attendance is kept).');
    }

    // ------------------------------------------------------------------ registers

    public function register(Request $request)
    {
        $sid = $this->sid();
        [$from, $to] = GateFormat::dayRange($request->query('date'));
        $date = $from->copy()->setTimezone(GateFormat::TZ)->toDateString();

        $visitors = GateVisitor::where('society_id', $sid)
            ->where(fn ($w) => $w->whereBetween('created_at', [$from, $to])->orWhereBetween('in_at', [$from, $to]))
            ->orderBy('id')->get();
        $att = GateAttendance::where('society_id', $sid)->where('att_date', $date)->orderBy('in_at')->get();
        $guards = SocietyGuard::where('society_id', $sid)->pluck('name', 'id');
        $staff = GateStaff::where('society_id', $sid)->get()->keyBy('id');

        return view('society.gate.register', [
            'date' => $date,
            'visitors' => GateFormat::visitors($visitors),
            'photosOn' => VisitorPhoto::enabled(),
            'attendance' => $att->map(fn ($a) => GateFormat::attendance($a,
                $a->person_type === 'guard' ? ($guards[$a->person_id] ?? 'Guard') : ($staff[$a->person_id]->name ?? 'Staff'),
                $a->person_type === 'guard' ? 'Security guard' : ($staff[$a->person_id]->staff_type ?? '')))->all(),
        ]);
    }

    /** GET /society/member-app/gate-register/{id}/photo - a visitor's live photo, this society only. */
    public function visitorPhoto(int $id)
    {
        return VisitorPhoto::response(GateVisitor::where('society_id', $this->sid())->where('id', $id)->first(),
            request()->query('size') === 'thumb', 'website', $this->sid(), request()->ip());
    }

    /** POST /society/member-app/gate-register/{id}/photo/delete */
    public function deleteVisitorPhoto(int $id)
    {
        $v = GateVisitor::where('society_id', $this->sid())->where('id', $id)->first();
        if (!$v) {
            abort(404);
        }
        $p = VisitorPhoto::enabled() ? \App\Models\GateVisitorPhoto::where('visitor_id', $v->id)->where('status', 'active')->first() : null;
        if ($p) {
            VisitorPhoto::delete($p, 'admin');
        }

        return back()->with('success', 'Photo of ' . $v->visitor_name . ' deleted.');
    }
}
