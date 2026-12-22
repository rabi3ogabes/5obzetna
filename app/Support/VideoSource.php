<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Turns an admin-entered video URL into something safe to render:
 *  - YouTube / Vimeo / Dailymotion page links are converted to their embed URL
 *  - direct .mp4/.webm/.m3u8 files are played with the native <video> element
 *  - any other https URL is embedded in a sandboxed iframe ONLY if its host is
 *    in the "allowed embed hosts" setting (prevents embedding arbitrary sites).
 */
class VideoSource
{
    public function __construct(
        public readonly string $kind,   // iframe | file
        public readonly string $url,
        public readonly ?string $mime = null,
    ) {}

    public static function from(?string $url): ?self
    {
        $url = trim((string) $url);
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';

        if ($scheme !== 'https' && ! app()->environment('local', 'testing')) {
            return null; // never mix insecure content into the page
        }

        // YouTube
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~', $url, $m)) {
            return new self('iframe', 'https://www.youtube-nocookie.com/embed/'.$m[1].'?rel=0');
        }
        // Vimeo
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return new self('iframe', 'https://player.vimeo.com/video/'.$m[1]);
        }
        // Dailymotion
        if (preg_match('~(?:dailymotion\.com/(?:embed/)?video/|dai\.ly/)([a-z0-9]+)~i', $url, $m)) {
            return new self('iframe', 'https://www.dailymotion.com/embed/video/'.$m[1]);
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimes = ['mp4' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg', 'm3u8' => 'application/x-mpegURL'];
        if (isset($mimes[$ext])) {
            return new self('file', $url, $mimes[$ext]);
        }

        if (in_array($host, Setting::embedHosts(), true)) {
            return new self('iframe', $url);
        }

        return null;
    }

    public static function hostAllowed(?string $url): bool
    {
        return trim((string) $url) === '' || self::from($url) !== null;
    }
}
