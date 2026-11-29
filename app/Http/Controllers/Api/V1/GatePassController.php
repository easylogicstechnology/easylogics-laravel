<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GateVisitor;
use App\Services\Gate\GateFormat;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Member app - Gate Pass: invite a guest in advance. The pass is a gate_visitors row that is already "allowed",
 * with a 6-digit code (shown as a QR in the app) that works on one day. The guard checks the code, then marks IN / OUT.
 */
class GatePassController extends Controller
{
    private function ready()
    {
        return GateVisitor::hasPasses() ? null
            : response()->json(['message' => 'Gate pass is not switched on yet. Please ask the society office.'], 503);
    }

    /** GET /api/v1/gate-passes - this flat's passes, newest first (last 60 days). */
    public function index(Request $request)
    {
        if ($r = $this->ready()) {
            return $r;
        }
        $m = $request->attributes->get('appMember');
        $list = GateVisitor::where('society_id', $m->society_id)->where('member_id', $m->id)->whereNotNull('pass_code')
            ->where('created_at', '>=', now()->subDays(60))->orderByDesc('valid_on')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => GateFormat::visitors($list), 'today' => GateFormat::today()]);
    }

    /** POST /api/v1/gate-passes {visitor_name, mobile?, purpose, people?, vehicle_no?, valid_on} */
    public function store(Request $request)
    {
        if ($r = $this->ready()) {
            return $r;
        }
        $m = $request->attributes->get('appMember');
        $today = GateFormat::today();
        $data = $request->validate([
            'visitor_name' => ['required', 'string', 'max:100'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'purpose' => ['required', Rule::in(GateVisitor::PURPOSES)],
            'people' => ['nullable', 'integer', 'min:1', 'max:50'],
            'vehicle_no' => ['nullable', 'string', 'max:20'],
            'valid_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . $today, 'before_or_equal:' . date('Y-m-d', strtotime($today . ' +30 days'))],
        ], [
            'valid_on.after_or_equal' => 'The pass date cannot be in the past.',
            'valid_on.before_or_equal' => 'A pass can be made up to 30 days ahead.',
        ]);

        // 6-digit code, unique among this society's passes that can still be used
        $code = null;
        for ($i = 0; $i < 20 && $code === null; $i++) {
            $try = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $taken = GateVisitor::where('society_id', $m->society_id)->where('pass_code', $try)
                ->whereIn('status', ['allowed', 'inside'])->exists();
            if (!$taken) {
                $code = $try;
            }
        }
        if ($code === null) {
            return response()->json(['message' => 'Could not make a pass right now. Please try again.'], 503);
        }

        $v = GateVisitor::create([
            'society_id' => (int) $m->society_id,
            'member_id' => (int) $m->id,
            'visitor_name' => $data['visitor_name'],
            'mobile' => $data['mobile'] ?? null,
            'purpose' => $data['purpose'],
            'people' => (int) ($data['people'] ?? 1),
            'vehicle_no' => isset($data['vehicle_no']) && $data['vehicle_no'] !== '' ? strtoupper($data['vehicle_no']) : null,
            'status' => 'allowed',
            'approved_by' => 'member',
            'decided_by_user_id' => $request->user()->id,
            'decided_at' => now(),
            'pass_code' => $code,
            'valid_on' => $data['valid_on'],
        ]);

        return response()->json(GateFormat::visitors([$v])[0], 201);
    }

    /** POST /api/v1/gate-passes/{id}/cancel - only a pass not used yet. */
    public function cancel(Request $request, int $id)
    {
        if ($r = $this->ready()) {
            return $r;
        }
        $m = $request->attributes->get('appMember');
        $v = GateVisitor::where('society_id', $m->society_id)->where('member_id', $m->id)->whereNotNull('pass_code')->where('id', $id)->first();
        if (!$v) {
            return response()->json(['message' => 'Pass not found'], 404);
        }
        if ($v->status !== 'allowed') {
            return response()->json(['message' => 'This pass was already used or cancelled.'], 409);
        }
        $v->update(['status' => 'cancelled']);

        return response()->json(GateFormat::visitors([$v])[0]);
    }
}
