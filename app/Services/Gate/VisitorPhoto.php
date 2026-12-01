<?php

namespace App\Services\Gate;

use App\Models\GateVisitor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Visitor live photo: checks the picture, keeps it on the PRIVATE disk (storage/app/private, never under public/)
 * and streams it back only to a caller that has already been checked for the visitor's society.
 *
 * File name: visitor-photos/{society_id}/{YYYY-MM}/{visitor_id}_{mobile digits}_{random}.{jpg|png|webp}
 * - linked to Society ID, Visitor Entry ID and the visitor's mobile number, and impossible to guess.
 */
class VisitorPhoto
{
    public const MAX_KB = 5120;                 // 5 MB (the app sends ~150-300 KB)

    public const MIN_SIDE = 120;                // smaller than this is not a usable face photo

    public const MAX_SIDE = 8000;

    private const TYPES = [IMAGETYPE_JPEG => ['image/jpeg', 'jpg'], IMAGETYPE_PNG => ['image/png', 'png'], IMAGETYPE_WEBP => ['image/webp', 'webp']];

    private const DIR = 'visitor-photos';

    /** True once the photo migration (2026_12_01_000001) has run. */
    public static function enabled(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('gate_visitors', 'photo_path');
    }

    /** Laravel validation rules for the "photo" upload field. */
    public static function rules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:' . self::MAX_KB];
    }

    /**
     * Checks the real file content (not just the name / browser type) and returns an error message or null.
     * Accepts only JPEG / PNG / WebP of a sensible size.
     */
    public static function problem(UploadedFile $file): ?string
    {
        if (!$file->isValid()) {
            return 'The photo did not upload completely. Please try again.';
        }
        if ($file->getSize() > self::MAX_KB * 1024) {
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
        if ($w > self::MAX_SIDE || $h > self::MAX_SIDE) {
            return 'The photo is too large. Please take it again.';
        }

        return null;
    }

    /** Saves the (already checked) photo for this visitor, replacing an older one. */
    public static function store(UploadedFile $file, GateVisitor $v, ?int $guardId): void
    {
        $info = getimagesize($file->getRealPath());
        $ext = self::TYPES[$info[2]][1];
        $mobile = substr(preg_replace('/\D/', '', (string) $v->mobile), -10) ?: 'na';
        $dir = self::DIR . '/' . (int) $v->society_id . '/' . now(GateFormat::TZ)->format('Y-m');
        $name = (int) $v->id . '_' . $mobile . '_' . Str::lower(Str::random(20)) . '.' . $ext;

        $disk = Storage::disk('local');
        $path = $disk->putFileAs($dir, $file, $name);
        if (!$path) {
            throw new \RuntimeException('Could not save the photo file.');
        }
        $old = $v->photo_path;
        $v->forceFill(['photo_path' => $path, 'photo_at' => now(), 'photo_guard_id' => $guardId])->save();
        if ($old && $old !== $path && self::ownPath($old, (int) $v->society_id)) {
            $disk->delete($old);
        }
    }

    /** Removes the photo file and clears the columns. */
    public static function delete(GateVisitor $v): void
    {
        if ($v->photo_path && self::ownPath($v->photo_path, (int) $v->society_id)) {
            Storage::disk('local')->delete($v->photo_path);
        }
        $v->forceFill(['photo_path' => null, 'photo_at' => null, 'photo_guard_id' => null])->save();
    }

    /**
     * The photo as an HTTP response (the caller has ALREADY scoped $v to the logged-in society / flat).
     * Private, not cached by shared proxies, never sniffed as HTML.
     */
    public static function response(?GateVisitor $v): Response
    {
        if (!$v || !$v->photo_path || !self::ownPath($v->photo_path, (int) $v->society_id)) {
            return response()->json(['message' => 'No photo for this visitor.'], 404);
        }
        $disk = Storage::disk('local');
        if (!$disk->exists($v->photo_path)) {
            return response()->json(['message' => 'No photo for this visitor.'], 404);
        }
        $ext = strtolower(pathinfo($v->photo_path, PATHINFO_EXTENSION));
        $type = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'application/octet-stream';

        return response($disk->get($v->photo_path), 200, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="visitor-' . (int) $v->id . '.' . $ext . '"',
        ]);
    }

    /** A stored path must stay inside this society's folder (no "..", no other society). */
    private static function ownPath(string $path, int $societyId): bool
    {
        return !str_contains($path, '..') && str_starts_with($path, self::DIR . '/' . $societyId . '/');
    }
}
