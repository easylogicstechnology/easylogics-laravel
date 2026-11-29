<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppComplaint;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ComplaintController extends Controller
{
    /** GET /api/v1/complaints?page=1 - this flat's complaints, newest first. */
    public function index(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $page = AppComplaint::where('society_id', $m->society_id)->where('member_id', $m->id)->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn ($c) => self::row($c)),
            'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
            'categories' => AppComplaint::CATEGORIES,
        ]);
    }

    /** POST /api/v1/complaints {category, title, description} */
    public function store(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $data = $request->validate([
            'category' => ['required', Rule::in(AppComplaint::CATEGORIES)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        $c = AppComplaint::create($data + [
            'society_id' => $m->society_id,
            'member_id' => $m->id,
            'user_id' => $request->user()->id,
            'status' => 'Open',
        ]);

        return response()->json(self::row($c), 201);
    }

    /** GET /api/v1/complaints/{id} */
    public function show(Request $request, int $id)
    {
        $m = $request->attributes->get('appMember');
        $c = AppComplaint::where('society_id', $m->society_id)->where('member_id', $m->id)->where('id', $id)->first();

        return $c ? response()->json(self::row($c)) : response()->json(['message' => 'Complaint not found'], 404);
    }

    public static function row(AppComplaint $c): array
    {
        return [
            'id' => $c->id,
            'category' => $c->category,
            'title' => $c->title,
            'description' => $c->description,
            'status' => $c->status,
            'resolution' => $c->resolution,
            'created_at' => $c->created_at?->format('Y-m-d H:i'),
            'resolved_at' => $c->resolved_at?->format('Y-m-d H:i'),
        ];
    }
}
