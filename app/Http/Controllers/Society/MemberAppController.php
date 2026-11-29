<?php

namespace App\Http\Controllers\Society;

use App\Http\Controllers\Controller;
use App\Models\AppComplaint;
use App\Models\AppNotice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Society login: notices for the member app and the complaints members raise there. */
class MemberAppController extends Controller
{
    private function societyId(): int
    {
        return (int) Auth::id();
    }

    public function notices()
    {
        $notices = AppNotice::where('society_id', $this->societyId())->where('status', 1)
            ->orderByDesc('is_pinned')->orderByDesc('published_at')->paginate(25);

        return view('society.member-app.notices', ['notices' => $notices, 'categories' => AppNotice::CATEGORIES]);
    }

    public function storeNotice(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'category' => ['required', Rule::in(AppNotice::CATEGORIES)],
            'is_pinned' => ['nullable', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        AppNotice::create([
            'society_id' => $this->societyId(),
            'title' => $data['title'],
            'body' => $data['body'],
            'category' => $data['category'],
            'is_pinned' => (bool) ($data['is_pinned'] ?? false),
            'published_at' => now(),
            'expires_at' => $data['expires_at'] ?? null,
            'created_by' => Auth::id(),
            'status' => 1,
        ]);

        return redirect()->route('society.memberApp.notices')->with('success', 'Notice posted. Members will see it in the app.');
    }

    public function removeNotice(int $id)
    {
        AppNotice::where('society_id', $this->societyId())->where('id', $id)->update(['status' => 0]);

        return redirect()->route('society.memberApp.notices')->with('success', 'Notice removed from the app.');
    }

    public function complaints(Request $request)
    {
        $status = $request->query('status');
        $complaints = AppComplaint::with('member:id,flat_no,member_name')
            ->where('society_id', $this->societyId())
            ->when(in_array($status, AppComplaint::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE status WHEN 'Open' THEN 0 WHEN 'In Progress' THEN 1 ELSE 2 END")->orderByDesc('id')->paginate(25);

        return view('society.member-app.complaints', ['complaints' => $complaints, 'statuses' => AppComplaint::STATUSES, 'status' => $status]);
    }

    public function updateComplaint(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(AppComplaint::STATUSES)],
            'resolution' => ['nullable', 'string', 'max:2000'],
        ]);
        $c = AppComplaint::where('society_id', $this->societyId())->where('id', $id)->firstOrFail();
        $c->status = $data['status'];
        $c->resolution = $data['resolution'] ?? $c->resolution;
        $c->resolved_at = in_array($data['status'], ['Resolved', 'Closed'], true) ? ($c->resolved_at ?? now()) : null;
        $c->save();

        return redirect()->route('society.memberApp.complaints', ['status' => $request->query('status')])->with('success', 'Complaint updated.');
    }
}
