<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Generated images wait in "ai-drafts/" until the admin saves the form that uses them.
 *
 * Each draft path is remembered in the admin's session, and only those paths are accepted
 * back from the form, so a forged field cannot attach an arbitrary file from the disk.
 * Unused drafts are deleted by the scheduler after two days.
 */
class ImageDrafts
{
    public const FOLDER = 'ai-drafts';

    private const SESSION_KEY = 'ai_image_drafts';

    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    /** Validate the bytes really are an image, store them and return the draft path. */
    public static function store(string $bytes): string
    {
        $path = self::FOLDER.'/'.now()->format('Y/m').'/'.Str::random(32).'.'.self::extension($bytes);
        Storage::disk('public')->put($path, $bytes);

        $drafts = array_slice(array_merge(session(self::SESSION_KEY, []), [$path]), -30);
        session([self::SESSION_KEY => $drafts]);

        return $path;
    }

    /**
     * Validate and store a generated image straight into its final folder, for background jobs
     * that have no admin session and no form to claim a draft. Returns the stored path.
     */
    public static function storeFinal(string $bytes, string $folder): string
    {
        $path = trim($folder, '/').'/'.now()->format('Y/m').'/'.Str::random(32).'.'.self::extension($bytes);
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    /** The file extension for valid image bytes; throws for anything else. */
    private static function extension(string $bytes): string
    {
        $info = strlen($bytes) <= 20 * 1024 * 1024 ? @getimagesizefromstring($bytes) : false;
        $extension = $info ? (self::TYPES[$info['mime']] ?? null) : null;
        if (! $extension || $info[0] < 64 || $info[1] < 64 || $info[0] > 8000 || $info[1] > 8000) {
            throw new AiException('The provider returned a file that is not a valid PNG, JPEG or WebP image.');
        }

        return $extension;
    }

    /** Is this a draft generated in the current session that still exists? */
    public static function owns(?string $path): bool
    {
        return is_string($path) && $path !== ''
            && in_array($path, session(self::SESSION_KEY, []), true)
            && Storage::disk('public')->exists($path);
    }

    /** Move a draft into its final folder and return the new path. */
    public static function claim(string $path, string $folder): string
    {
        $final = $folder.'/'.now()->format('Y/m').'/'.basename($path);
        Storage::disk('public')->move($path, $final);
        session([self::SESSION_KEY => array_values(array_diff(session(self::SESSION_KEY, []), [$path]))]);

        return $final;
    }

    /** Delete drafts older than the given number of hours. Returns how many were removed. */
    public static function prune(int $hours = 48): int
    {
        $disk = Storage::disk('public');
        $removed = 0;
        foreach ($disk->allFiles(self::FOLDER) as $file) {
            if ($disk->lastModified($file) < now()->subHours($hours)->getTimestamp()) {
                $disk->delete($file);
                $removed++;
            }
        }

        return $removed;
    }
}
