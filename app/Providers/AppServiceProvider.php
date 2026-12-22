<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Page;
use App\Models\Setting;
use App\Support\MailSettings;
use App\Support\Seo;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One SEO object per request, filled by controllers and printed by the layout.
        $this->app->scoped(Seo::class);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Paginator::defaultView('partials.pagination');
        View::share('cspNonce', ''); // overwritten per request by SecurityHeaders

        if ($this->app->isProduction() && str_starts_with(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // SMTP settings saved in Admin → Email override .env. Applied when mail is first used,
        // so requests that send nothing never read the encrypted password.
        $this->app->afterResolving('mail.manager', function () {
            rescue(fn () => MailSettings::apply(), report: true);
        });

        RateLimiter::for('forms', fn (Request $r) => [
            Limit::perMinute(5)->by('forms:'.$r->ip()),
            Limit::perDay(50)->by('forms-day:'.$r->ip()),
        ]);
        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(10)->by('login:'.$r->ip()));
        // AI calls cost money: cap them per admin.
        RateLimiter::for('ai', fn (Request $r) => [
            Limit::perMinute(10)->by('ai:'.$r->user()?->id),
            Limit::perDay(300)->by('ai-day:'.$r->user()?->id),
        ]);

        View::composer(['layouts.app', 'front.*'], function ($view) {
            $view->with('settings', Setting::allCached());
            $view->with('seo', app(Seo::class));
            try {
                // Only plain arrays go into the cache (Laravel 13 forbids unserializing objects); hydrate() builds models without a query.
                $view->with('navCategories', Category::hydrate(Cache::remember('nav:categories', now()->addHour(),
                    fn () => Category::query()->active()->where('show_in_menu', true)->get(['id', 'name', 'slug'])->toArray())));
                $view->with('footerPages', Page::hydrate(Cache::remember('nav:pages', now()->addHour(),
                    fn () => Page::query()->where('is_published', true)->where('show_in_footer', true)->orderBy('sort_order')->get(['id', 'title', 'slug'])->toArray())));
            } catch (Throwable) {
                $view->with('navCategories', collect())->with('footerPages', collect());
            }
        });

        View::composer('layouts.admin', function ($view) {
            $view->with('settings', Setting::allCached());
            $view->with('unreadMessages', ContactMessage::whereNull('read_at')->count());
        });
    }
}
