<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppNotice;
use Illuminate\Http\Request;

class NoticeController extends Controller
{
    /** GET /api/v1/notices?page=1 - the society's visible notices, pinned first. */
    public function index(Request $request)
    {
        $page = AppNotice::visible($request->attributes->get('appSocietyId'))
            ->orderByDesc('is_pinned')->orderByDesc('published_at')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn ($n) => self::row($n)),
            'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    /** GET /api/v1/notices/{id} */
    public function show(Request $request, int $id)
    {
        $n = AppNotice::visible($request->attributes->get('appSocietyId'))->where('id', $id)->first();

        return $n ? response()->json(self::row($n, true)) : response()->json(['message' => 'Notice not found'], 404);
    }

    public static function row(AppNotice $n, bool $full = false): array
    {
        return [
            'id' => $n->id,
            'title' => $n->title,
            'category' => $n->category,
            'pinned' => (bool) $n->is_pinned,
            'published_at' => $n->published_at?->format('Y-m-d H:i'),
            'body' => $full ? $n->body : mb_strimwidth(strip_tags($n->body), 0, 160, '…'),
        ];
    }
}
