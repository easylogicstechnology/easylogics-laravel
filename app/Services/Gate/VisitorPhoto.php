<?php

namespace App\Services\Gate;

use App\Models\GateVisitor;
use App\Models\GateVisitorPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Visitor live photo (v2) - files on the PRIVATE disk, only a reference in MySQL (gate_visitor_photos).
 *
 *  - The upload is checked by its real content (JPEG / PNG / WebP, size, dimensions).
 *  - It is re-encoded as JPEG (EXIF / GPS removed, rotated upright, longest side <= max_side, ~target_kb)
 *    plus a small thumbnail for lists. Only these two files are kept - no duplicate original.
 *  - Files: visitor-photos/{society}/{YYYY}/{MM}/{uuid}.jpg and {uuid}_t.jpg (unguessable, no personal data in the name).
 *  - Served only through login-checked, society / flat scoped routes; full-size views are logged.
 *  - Removed by the retention job (visitors:photos-cleanup) or by the society admin: the file is deleted,
 *    the row stays with status "deleted" so the visitor history is kept.
 */
class VisitorPhoto
{
    private const TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];

    private const MIN_SIDE = 120;

    private const MAX_INPUT_SIDE = 8000;

    /** True once the photo migration (2026_12_02_000001) has run. */
    public static function enabled(): bool
    {
        static $has = null;

        return $has ??= Schema::hasTable('gate_visitor_photos');
    }

    public static function disk()
    {
        return Storage::disk(config('visitor_photos.disk', 'local'));
    }

    /** Society-wise settings (retention days, app target size), falling back to config defaults. */
    public static function settings(int $societyId): array
    {
        $row = Schema::hasTable('gate_photo_settings') ? DB::table('gate_photo_settings')->where('society_id', $societyId)->first() : null;

        return [
            'approved_days' => max(1, (int) ($row->approved_days ?? config('visitor_photos.approved_days', 30))),
            'rejected_days' => max(1, (int) ($row->rejected_days ?? config('visitor_photos.rejected_days', 7))),
            'target_kb' => max(60, min(500, (int) ($row->max_kb ?? config('visitor_photos.target_kb', 150)))),
            'max_side' => (int) config('visitor_photos.max_side', 1280),
        ];
    }

    /** Laravel validation rules for the "photo" upload field. */
    public static function rules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp',
            'max:' . (int) config('visitor_photos.max_upload_kb', 5120)];
    }

    /** Checks the real file content and returns an error message or null. */
    public static function problem(UploadedFile $file): ?string
    {
        if (!$file->isValid()) {
            return 'The photo did not upload completely. Please try again.';
        }
        if ($file->getSize() > (int) config('visitor_photos.max_upload_kb', 5120) * 1024) {
            return 'The photo is too large (max 5 MB).';
        }
        $info = @getimagesize($file->getRealPath());
        if (!$info || !isset(self::TYPES[$info[2]])) {
            return 'Please take a JPG, PNG or WebP photo.';
        }
        [$w, $h] = $info;
        if ($w < self::MIN_SIDE || $h < self::MIN_SIDE) {
            return 'The photo is too small. Please take it again.';
        }
        if ($w > self::MAX_INPUT_SIDE || $h > self::MAX_INPUT_SIDE) {
            return 'The photo is too large. Please take it again.';
        }

        return null;
    }

    /** visitor id => photo row (stdClass) for a list of visitors - one query, no N+1. */
    public static function forVisitors(array $visitorIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $visitorIds))));
        if (!$ids || !self::enabled()) {
            return [];
        }

        return DB::table('gate_visitor_photos')->whereIn('visitor_id', $ids)
            ->get(['id', 'visitor_id', 'status', 'thumb_path', 'created_at', 'updated_at'])
            ->keyBy('visitor_id')->all();
    }

    /** Saves the (already checked) photo for this visitor, replacing an older one. */
    public static function store(UploadedFile $file, GateVisitor $v, ?int $guardId): GateVisitorPhoto
    {
        $sid = (int) $v->society_id;
        $set = self::settings($sid);
        [$main, $mime, $w, $h, $thumb] = self::process($file->getRealPath(), $set['max_side'], $set['target_kb']);

        $now = now(GateFormat::TZ);
        $dir = config('visitor_photos.dir', 'visitor-photos') . '/' . $sid . '/' . $now->format('Y') . '/' . $now->format('m');
        $uuid = (string) Str::uuid();
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $mainPath = "$dir/$uuid.$ext";
        $thumbPath = $thumb !== null ? "$dir/{$uuid}_t.jpg" : null;

        $disk = self::disk();
        if (!$disk->put($mainPath, $main)) {
            throw new \RuntimeException('Could not save the photo file.');
        }
        if ($thumbPath && !$disk->put($thumbPath, $thumb)) {
            $thumbPath = null;
        }

        $old = GateVisitorPhoto::where('visitor_id', $v->id)->first();
        $oldFiles = $old ? array_filter([$old->photo_path, $old->thumb_path]) : [];
        $row = GateVisitorPhoto::updateOrCreate(['visitor_id' => $v->id], [
            'society_id' => $sid,
            'flat_id' => (int) $v->member_id,
            'photo_path' => $mainPath,
            'thumb_path' => $thumbPath,
            'photo_mime_type' => $mime,
            'photo_size' => strlen($main),
            'thumb_size' => $thumb !== null && $thumbPath ? strlen($thumb) : null,
            'width' => $w,
            'height' => $h,
            'status' => 'active',
            'deleted_reason' => null,
            'deleted_at' => null,
            'guard_id' => $guardId,
        ]);
        foreach ($oldFiles as $f) {
            if ($f !== $mainPath && $f !== $thumbPath && self::ownPath($f, $sid)) {
                $disk->delete($f);
            }
        }

        return $row;
    }

    /** Deletes the files and marks the row deleted (the visitor entry and its history stay). */
    public static function delete(GateVisitorPhoto $p, string $reason): void
    {
        $disk = self::disk();
        foreach (array_filter([$p->photo_path, $p->thumb_path]) as $f) {
            if (self::ownPath($f, (int) $p->society_id)) {
                $disk->delete($f);
            }
        }
        $p->forceFill(['photo_path' => null, 'thumb_path' => null, 'status' => 'deleted', 'deleted_reason' => $reason, 'deleted_at' => now()])->save();
    }

    /**
     * The picture as an HTTP response. The caller has ALREADY scoped $v to the logged-in society / flat.
     * $thumb = list thumbnail (falls back to the full photo); full-size views are logged.
     */
    public static function response(?GateVisitor $v, bool $thumb = false, string $viewerRole = '', ?int $viewerId = null, ?string $ip = null): Response
    {
        $p = ($v && self::enabled()) ? GateVisitorPhoto::where('visitor_id', $v->id)->where('society_id', $v->society_id)->first() : null;
        if (!$p || $p->status !== 'active' || !$p->photo_path) {
            return response()->json(['message' => 'No photo for this visitor.'], 404);
        }
        $path = ($thumb && $p->thumb_path) ? $p->thumb_path : $p->photo_path;
        $disk = self::disk();
        if (!self::ownPath($path, (int) $p->society_id) || !$disk->exists($path)) {
            return response()->json(['message' => 'No photo for this visitor.'], 404);
        }
        $isThumb = $path === $p->thumb_path;
        if (!$isThumb && config('visitor_photos.log_views', true) && Schema::hasTable('gate_photo_access_log')) {
            try {
                DB::table('gate_photo_access_log')->insert(['photo_id' => $p->id, 'visitor_id' => $p->visitor_id, 'society_id' => $p->society_id,
                    'viewer_role' => substr($viewerRole, 0, 12), 'viewer_id' => $viewerId, 'ip' => $ip ? substr($ip, 0, 45) : null, 'created_at' => now()]);
            } catch (\Throwable $e) {
                Log::warning('visitor photo view log failed: ' . $e->getMessage());
            }
        }
        $etag = '"' . md5($path) . '"';

        return response($disk->get($path), 200, [
            'Content-Type' => $isThumb ? 'image/jpeg' : ($p->photo_mime_type ?: 'image/jpeg'),
            'Cache-Control' => 'private, max-age=86400',      // the file at this path never changes (a retake gets a new path)
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="visitor-' . (int) $p->visitor_id . ($isThumb ? '-thumb' : '') . '.jpg"',
        ]);
    }

    /**
     * Retention: deletes photo files older than the society's limits. Pending ("waiting") photos are never deleted.
     * Returns ['approved' => n, 'rejected' => n].
     */
    public static function cleanup(bool $dryRun = false, ?int $onlySociety = null): array
    {
        $done = ['approved' => 0, 'rejected' => 0];
        if (!self::enabled()) {
            return $done;
        }
        $groups = ['approved' => ['allowed', 'inside', 'out'], 'rejected' => ['denied', 'cancelled']];
        $societies = DB::table('gate_visitor_photos')->where('status', 'active')
            ->when($onlySociety, fn ($q) => $q->where('society_id', $onlySociety))->distinct()->pluck('society_id');
        foreach ($societies as $sid) {
            $set = self::settings((int) $sid);
            foreach ($groups as $key => $statuses) {
                $cutoff = now()->subDays($set[$key . '_days']);
                GateVisitorPhoto::query()
                    ->join('gate_visitors as v', 'v.id', '=', 'gate_visitor_photos.visitor_id')
                    ->where('gate_visitor_photos.society_id', $sid)
                    ->where('gate_visitor_photos.status', 'active')
                    ->whereIn('v.status', $statuses)
                    ->where('gate_visitor_photos.created_at', '<', $cutoff)
                    ->select('gate_visitor_photos.*')
                    ->chunkById(200, function ($rows) use (&$done, $key, $dryRun) {
                        foreach ($rows as $p) {
                            if (!$dryRun) {
                                self::delete($p, 'retention_' . $key);
                            }
                            $done[$key]++;
                        }
                    }, 'gate_visitor_photos.id', 'id');
            }
        }

        return $done;
    }

    /**
     * Re-encodes the upload: upright, EXIF/GPS removed, longest side <= $maxSide, about $targetKb, plus a thumbnail.
     * Returns [bytes, mime, width, height, thumbBytes|null]. Without GD the checked original is kept as-is (no thumbnail).
     */
    private static function process(string $src, int $maxSide, int $targetKb): array
    {
        $info = getimagesize($src);
        $mime = self::TYPES[$info[2]];
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return [file_get_contents($src), $mime, (int) $info[0], (int) $info[1], null];
        }
        $img = @imagecreatefromstring(file_get_contents($src));
        if (!$img) {
            return [file_get_contents($src), $mime, (int) $info[0], (int) $info[1], null];
        }
        // turn upright from the camera's EXIF orientation (the EXIF data itself is dropped by re-encoding)
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (int) (@exif_read_data($src)['Orientation'] ?? 1);
            $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($angle) {
                $r = imagerotate($img, $angle, 0);
                if ($r) {
                    imagedestroy($img);
                    $img = $r;
                }
            }
        }
        $img = self::fit($img, $maxSide);
        $w = imagesx($img);
        $h = imagesy($img);

        $main = '';
        foreach ([82, 74, 66, 58, 50] as $q) {
            $main = self::jpeg($img, $q);
            if (strlen($main) <= $targetKb * 1024 * 1.25) {
                break;
            }
        }
        $t = self::fit($img, (int) config('visitor_photos.thumb_side', 240), true);
        $thumb = self::jpeg($t, 70);
        if ($t !== $img) {
            imagedestroy($t);
        }
        imagedestroy($img);

        return [$main, 'image/jpeg', $w, $h, $thumb];
    }

    /** Scales so the longest side is <= $side (on a white background, so PNG transparency is not black). */
    private static function fit(\GdImage $img, int $side, bool $copy = false): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $side / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        if ($scale === 1 && !$copy && imageistruecolor($img) && !self::hasAlpha($img)) {
            return $img;
        }
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        if (!$copy) {
            imagedestroy($img);
        }

        return $out;
    }

    private static function hasAlpha(\GdImage $img): bool
    {
        return imagecolortransparent($img) >= 0 || (imageistruecolor($img) && (imagecolorat($img, 0, 0) >> 24) > 0);
    }

    private static function jpeg(\GdImage $img, int $quality): string
    {
        ob_start();
        imageinterlace($img, true);   // progressive JPEG - shows quickly on slow mobile data
        imagejpeg($img, null, $quality);

        return (string) ob_get_clean();
    }

    /** A stored path must stay inside this society's folder (no "..", no other society). */
    private static function ownPath(string $path, int $societyId): bool
    {
        return !str_contains($path, '..') && str_starts_with($path, config('visitor_photos.dir', 'visitor-photos') . '/' . $societyId . '/');
    }
}
