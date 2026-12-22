<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The admin panel is in English whatever the public site language is. */
class AdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(config('site.admin_locale', 'en'));

        return $next($request);
    }
}
