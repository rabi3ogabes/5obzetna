<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds a strict Content-Security-Policy (with a per-request nonce for the few
 * inline scripts we need) plus the standard hardening headers.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Str::random(24);
        app()->instance('csp-nonce', $nonce);
        View::share('cspNonce', $nonce);

        $response = $next($request);

        $frameHosts = collect(Setting::embedHosts())
            ->merge(['www.youtube-nocookie.com', 'www.youtube.com', 'player.vimeo.com', 'www.dailymotion.com'])
            ->unique()->map(fn ($h) => 'https://'.$h)->implode(' ');

        $ga = 'https://www.googletagmanager.com https://*.google-analytics.com https://*.analytics.google.com';

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' https://www.googletagmanager.com",
            "style-src 'self'",
            "img-src 'self' data: https:",
            "media-src 'self' https: blob:",
            "font-src 'self'",
            "connect-src 'self' {$ga}",
            "frame-src {$frameHosts}",
            "frame-ancestors 'self'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]).($request->isSecure() ? '; upgrade-insecure-requests' : '');

        $headers = [
            'Content-Security-Policy' => $csp,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $key => $value) {
            if (! $response->headers->has($key)) {
                $response->headers->set($key, $value);
            }
        }
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
