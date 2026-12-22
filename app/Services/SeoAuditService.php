<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Movie;
use App\Models\Page;
use App\Models\SeoAudit;
use App\Models\Setting;
use App\Support\Seo;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Renders site pages internally (no network needed) and stores an SEO score and
 * checklist for each one, plus site-wide technical checks.
 */
class SeoAuditService
{
    public function __construct(private SeoAnalyzer $analyzer) {}

    /** Audit one model (movie, category, page) or a static route. */
    public function audit(string $url, string $label, ?Model $model = null, ?string $keyword = null, int $minWords = 300): SeoAudit
    {
        [$status, $html] = $this->render($url);
        $result = $this->analyzer->analyze($html, $url, [
            'focus_keyword' => $keyword,
            'min_words' => $minWords,
            'status' => $status,
        ]);

        return SeoAudit::query()->updateOrCreate(
            $model
                ? ['auditable_type' => $model->getMorphClass(), 'auditable_id' => $model->getKey()]
                : ['url' => $url, 'auditable_type' => null],
            ['url' => $url, 'label' => $label, 'score' => $result['score'], 'checks' => $result['checks']],
        );
    }

    public function auditModel(Model $model): ?SeoAudit
    {
        return match (true) {
            $model instanceof Movie => $model->is_published
                ? $this->audit($model->url(), $model->title, $model, $model->focus_keyword, 150)
                : null,
            $model instanceof Category => $model->is_active
                ? $this->audit($model->url(), 'Category: '.$model->name, $model, $model->focus_keyword, 150)
                : null,
            $model instanceof Page => $model->is_published
                ? $this->audit($model->url(), 'Page: '.$model->title, $model, $model->focus_keyword, 200)
                : null,
            default => null,
        };
    }

    /** Audit the whole site. Returns number of audited URLs. */
    public function auditAll(?callable $progress = null): int
    {
        $count = 0;
        $this->audit(route('home'), 'Home page', null, null, 150);
        $this->audit(route('contact'), 'Contact page', null, null, 50);
        $count += 2;

        foreach ([Category::query()->where('is_active', true), Page::query()->where('is_published', true), Movie::query()->published()] as $query) {
            $query->chunkById(100, function ($models) use (&$count, $progress) {
                foreach ($models as $model) {
                    $this->auditModel($model);
                    $count++;
                    $progress && $progress($count);
                }
            });
        }

        // Remove audits of content that was deleted or unpublished.
        SeoAudit::query()->whereNotNull('auditable_type')->where('updated_at', '<', now()->subMinutes(30))->delete();

        return $count;
    }

    /**
     * Render a URL through the HTTP kernel in-process, as an anonymous visitor.
     * The current request, session and logged-in user are saved and restored so
     * this is safe to call from inside an admin request.
     *
     * @return array{0:int,1:string}
     */
    public function render(string $url): array
    {
        $app = app();
        $kernel = $app->make(Kernel::class);
        $originalRequest = $app->bound('request') ? $app->make('request') : null;
        $route = Route::current();

        $session = $app->bound('session.store') ? $app->make('session.store') : null;
        $sessionId = $session?->getId();
        $sessionData = $session?->all();
        $sessionStarted = $session?->isStarted();
        $user = Auth::guard()->user();

        $request = Request::create($url, 'GET', server: [
            'HTTP_USER_AGENT' => 'SiteSeoAuditBot/1.0',
            'HTTP_ACCEPT' => 'text/html',
        ]);

        try {
            Auth::guard()->forgetUser();
            $app->forgetInstance(Seo::class);
            $response = $kernel->handle($request);

            return [$response->getStatusCode(), (string) $response->getContent()];
        } catch (Throwable $e) {
            report($e);

            return [500, ''];
        } finally {
            $app->forgetInstance(Seo::class);
            if ($originalRequest) {
                $app->instance('request', $originalRequest);
                Facade::clearResolvedInstance('request');
                if ($route) {
                    $originalRequest->setRouteResolver(fn () => $route);
                }
            }
            if ($session && $sessionId) {
                $session->setId($sessionId);
                if ($sessionStarted) {
                    $session->start();
                }
                $session->flush();
                $session->replace($sessionData ?? []);
            }
            if ($user) {
                Auth::guard()->setUser($user);
            }
        }
    }

    /** Site-wide technical checks shown on the SEO dashboard. */
    public function siteChecks(): array
    {
        $checks = [];
        $add = function (string $label, bool|string $status, string $message) use (&$checks) {
            $checks[] = ['label' => $label, 'status' => is_bool($status) ? ($status ? 'pass' : 'fail') : $status, 'message' => $message];
        };

        $https = str_starts_with(config('app.url'), 'https://');
        $add('HTTPS', $https, $https ? 'APP_URL uses https.' : 'Set APP_URL to https:// and install an SSL certificate (ranking factor).');
        $add('Debug mode off', ! config('app.debug') ? 'pass' : (app()->isProduction() ? 'fail' : 'warn'),
            config('app.debug') ? 'APP_DEBUG=true leaks errors; set it to false in production.' : 'Debug mode is disabled.');
        $add('XML sitemap', true, 'Available at '.route('sitemap.index').' — submit it in Google Search Console.');
        $add('robots.txt', true, 'Generated at '.url('robots.txt').' and points to the sitemap.');
        $add('Search Console verification', (bool) Setting::get('google_site_verification') ?: 'warn',
            Setting::get('google_site_verification') ? 'Google verification meta tag is set.' : 'Add your Google Search Console verification code in Settings.');
        $add('Analytics', (bool) Setting::get('google_analytics_id') ?: 'warn',
            Setting::get('google_analytics_id') ? 'Google Analytics is installed.' : 'Optional: add a GA4 measurement ID in Settings (built-in stats work without it).');
        $add('Default share image', (bool) Setting::get('og_image') ?: 'warn',
            Setting::get('og_image') ? 'Default Open Graph image is set.' : 'Upload a default social share image in Settings.');
        $add('Site description', mb_strlen((string) Setting::get('site_description')) >= 70 ?: 'warn', 'The home page meta description comes from Settings → Site description.');

        $noDesc = Movie::query()->published()->where(fn ($q) => $q->whereNull('description')->orWhere('description', ''))->count();
        $add('Movies with description', $noDesc === 0 ?: 'warn', $noDesc ? "{$noDesc} published titles have no description (thin content)." : 'Every published title has a description.');

        $noPoster = Movie::query()->published()->whereNull('poster')->count();
        $add('Movies with poster', $noPoster === 0 ?: 'warn', $noPoster ? "{$noPoster} published titles have no poster image." : 'Every published title has a poster.');

        $dupes = Movie::query()->published()->select('title', DB::raw('count(*) as c'))->groupBy('title')->having('c', '>', 1)->count();
        $add('Unique titles', $dupes === 0 ?: 'warn', $dupes ? "{$dupes} titles are used by more than one item (duplicate titles)." : 'No duplicate titles.');

        $privacy = Page::query()->where('slug', 'privacy-policy')->where('is_published', true)->exists();
        $add('Policy pages', $privacy, $privacy ? 'Privacy policy and legal pages are published.' : 'Publish the privacy policy page.');

        return $checks;
    }
}
