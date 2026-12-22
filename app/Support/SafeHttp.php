<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Outbound HTTP for admin features (content import, image download) with
 * SSRF protection: only http(s), public IPs only (checked on every redirect hop),
 * strict timeouts and a response size cap.
 */
class SafeHttp
{
    public const MAX_BYTES = 3_000_000;

    public const USER_AGENT = 'Mozilla/5.0 (compatible; SiteImporter/1.0)';

    /**
     * Throws unless the URL is http(s) on an allowed port and every IP its host resolves to is public.
     *
     * @return string the validated IP, so the request can be pinned to it (prevents DNS rebinding)
     */
    public static function assertPublicUrl(string $url): string
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('Only public http(s) URLs are allowed.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('URLs with credentials are not allowed.');
        }
        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443, 8080, 8443], true)) {
            throw new RuntimeException('This port is not allowed.');
        }

        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        if ($ips === []) {
            throw new RuntimeException('Host could not be resolved.');
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('URLs pointing to private or reserved networks are blocked.');
            }
        }

        return $ips[0];
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $ips = [];
        foreach ($records as $r) {
            $ips[] = $r['ip'] ?? $r['ipv6'] ?? null;
        }
        $ips = array_values(array_filter($ips));

        if ($ips === []) {
            $fallback = gethostbynamel($host) ?: [];
            $ips = $fallback;
        }

        return $ips;
    }

    /**
     * GET a URL, following up to 3 redirects manually so each hop is validated.
     *
     * @return array{body: string, url: string, content_type: string}
     */
    public static function get(string $url, int $maxBytes = self::MAX_BYTES): array
    {
        for ($hop = 0; $hop <= 3; $hop++) {
            $ip = self::assertPublicUrl($url);
            $parts = parse_url($url);
            $port = $parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80);
            $pin = trim($parts['host'], '[]').':'.$port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip);

            // No 'stream' option: Guzzle sends streamed requests through its stream handler, which
            // ignores curl options and would drop the DNS pin. The progress callback aborts a download
            // as soon as it (or its announced Content-Length) passes the size cap.
            $tooLarge = false;
            try {
                $response = Http::withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept' => 'text/html,application/xhtml+xml,image/*;q=0.9,*/*;q=0.8',
                ])->withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => [$pin]],
                    'progress' => static function ($total, $done) use ($maxBytes, &$tooLarge) {
                        if ($total > $maxBytes || $done > $maxBytes) {
                            $tooLarge = true;
                            throw new RuntimeException('Remote response is too large.');
                        }
                    },
                ])->connectTimeout(5)->timeout(15)->get($url);
            } catch (Throwable $e) {
                // Guzzle wraps the progress callback's exception in a vague one: say what happened.
                throw $tooLarge ? new RuntimeException('Remote response is too large.') : $e;
            }

            if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                $location = $response->header('Location');
                if (! $location) {
                    break;
                }
                $url = self::absolute($location, $url);

                continue;
            }

            if (! $response->successful()) {
                throw new RuntimeException('Remote server answered HTTP '.$response->status().'.');
            }

            $body = $response->body();
            if (strlen($body) > $maxBytes) {
                throw new RuntimeException('Remote response is too large.');
            }

            return ['body' => $body, 'url' => $url, 'content_type' => strtolower($response->header('Content-Type'))];
        }

        throw new RuntimeException('Too many redirects.');
    }

    public static function absolute(string $href, string $base): string
    {
        $href = trim($href);
        if ($href === '' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            return $href;
        }
        $b = parse_url($base);
        $origin = ($b['scheme'] ?? 'https').'://'.($b['host'] ?? '').(isset($b['port']) ? ':'.$b['port'] : '');
        if (str_starts_with($href, '//')) {
            return ($b['scheme'] ?? 'https').':'.$href;
        }
        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');

        return $origin.$dir.$href;
    }
}
