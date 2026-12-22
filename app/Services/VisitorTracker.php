<?php

namespace App\Services;

use App\Models\Episode;
use App\Models\Movie;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Privacy-friendly analytics. We never store the raw IP address: visitors are
 * identified by sha256(app key + day + IP + user agent), so a visitor can be
 * counted as unique for one day but cannot be tracked across days or identified.
 */
class VisitorTracker
{
    private const BOT_PATTERN = '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|telegram|preview|curl|wget|python|headless|lighthouse|pingdom|uptime|monitor|scrapy|httpclient|go-http|java\//i';

    public function shouldTrack(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return false;
        }
        if ($request->ajax() || $request->expectsJson() || $request->header('Purpose') === 'prefetch'
            || $request->header('Sec-Purpose') !== null) {
            return false;
        }
        $adminPath = trim(config('site.admin_path'), '/');
        if ($request->is($adminPath, $adminPath.'/*', 'sitemap*', 'robots.txt', 'up', 'feed', 'storage/*', 'search/suggest')) {
            return false;
        }
        if ($request->user()?->is_admin) {
            return false; // don't count the admin's own browsing
        }
        $ua = (string) $request->userAgent();

        return $ua !== '' && ! preg_match(self::BOT_PATTERN, $ua);
    }

    public function record(Request $request, Response $response): void
    {
        try {
            if (! $this->shouldTrack($request, $response)) {
                return;
            }

            $ua = (string) $request->userAgent();
            $visitorHash = hash('sha256', config('app.key').'|'.now()->toDateString().'|'.$request->ip().'|'.$ua);

            /** @var Model|null $visitable */
            $visitable = $request->attributes->get('visitable');
            $referrerHost = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
            if ($referrerHost === $request->getHost()) {
                $referrerHost = null;
            }

            Visit::create([
                'visitor_hash' => $visitorHash,
                'session_hash' => $request->hasSession() ? hash('sha256', $request->session()->getId()) : null,
                'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 500),
                'route_name' => $request->route()?->getName(),
                'visitable_type' => $visitable?->getMorphClass(),
                'visitable_id' => $visitable?->getKey(),
                'referrer_host' => $referrerHost ? mb_substr($referrerHost, 0, 255) : null,
                'utm_source' => mb_substr((string) $request->query('utm_source'), 0, 100) ?: null,
                'device' => $this->device($ua),
                'browser' => $this->browser($ua),
                'os' => $this->os($ua),
                'country' => $this->country($request),
                'locale' => mb_substr((string) $request->getPreferredLanguage(), 0, 10) ?: null,
            ]);

            // Count one view per visitor per day per item.
            if ($visitable instanceof Movie || $visitable instanceof Episode) {
                $key = 'viewed:'.$visitable->getMorphClass().':'.$visitable->getKey().':'.$visitorHash;
                if (Cache::add($key, 1, now()->endOfDay())) {
                    $visitable->newQuery()->whereKey($visitable->getKey())->increment('views');
                    if ($visitable instanceof Episode) {
                        Movie::query()->whereKey($visitable->movie_id)->increment('views');
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('Visit tracking failed: '.$e->getMessage());
        }
    }

    private function device(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/ipad|tablet|kindle|silk|(android(?!.*mobile))/i', $ua) => 'tablet',
            (bool) preg_match('/mobi|iphone|ipod|android|blackberry|opera mini|iemobile/i', $ua) => 'mobile',
            (bool) preg_match('/smart-?tv|hbbtv|appletv|googletv|roku|webos|tizen/i', $ua) => 'tv',
            default => 'desktop',
        };
    }

    private function browser(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Other',
        };
    }

    private function os(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/android/i', $ua) => 'Android',
            (bool) preg_match('/iphone|ipad|ipod/i', $ua) => 'iOS',
            (bool) preg_match('/windows/i', $ua) => 'Windows',
            (bool) preg_match('/mac os x|macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/linux/i', $ua) => 'Linux',
            default => 'Other',
        };
    }

    /** Country code from a CDN header (Cloudflare / CloudFront / Fastly) when available. */
    private function country(Request $request): ?string
    {
        foreach (['CF-IPCountry', 'CloudFront-Viewer-Country', 'X-Country-Code'] as $header) {
            $code = strtoupper((string) $request->header($header));
            if (preg_match('/^[A-Z]{2}$/', $code) && $code !== 'XX') {
                return $code;
            }
        }

        return null;
    }
}
