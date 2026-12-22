<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Lightweight bot protection without third-party captchas:
 *  - honeypot field ("website") that humans never fill
 *  - encrypted timestamp: forms submitted < 3 s after render or older than 1 day are rejected
 * Combined with route rate limiting this stops most spam.
 */
class SpamGuard
{
    public static function stamp(): string
    {
        return encrypt(time());
    }

    public static function check(Request $request): void
    {
        if (filled($request->input('website'))) {
            throw ValidationException::withMessages(['message' => __('Your message could not be sent.')]);
        }

        try {
            $started = (int) decrypt((string) $request->input('_started'));
        } catch (\Throwable) {
            $started = 0;
        }

        $elapsed = time() - $started;
        if ($started === 0 || $elapsed < 3 || $elapsed > 86400) {
            throw ValidationException::withMessages(['message' => __('Please reload the page and try again.')]);
        }
    }
}
