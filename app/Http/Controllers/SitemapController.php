<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Movie;
use App\Models\Page;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    private const PER_FILE = 5000;

    public function index()
    {
        $xml = Cache::remember('sitemap:index', now()->addHour(), function () {
            $files = [
                ['loc' => route('sitemap.static'), 'lastmod' => Page::max('updated_at') ?? now()],
                ['loc' => route('sitemap.categories'), 'lastmod' => Category::max('updated_at') ?? now()],
            ];
            $pages = max(1, (int) ceil(Movie::query()->published()->count() / self::PER_FILE));
            for ($i = 1; $i <= $pages; $i++) {
                $files[] = ['loc' => route('sitemap.movies', $i), 'lastmod' => Movie::query()->published()->max('updated_at') ?? now()];
            }

            return view('sitemap.index', compact('files'))->render();
        });

        return $this->xml($xml);
    }

    public function static()
    {
        $urls = collect([
            ['loc' => route('home'), 'changefreq' => 'daily', 'priority' => '1.0', 'lastmod' => Movie::query()->published()->max('updated_at')],
            ['loc' => route('contact'), 'changefreq' => 'yearly', 'priority' => '0.3', 'lastmod' => null],
        ])->merge(Page::query()->where('is_published', true)->get()->map(fn (Page $p) => [
            'loc' => $p->url(), 'changefreq' => 'yearly', 'priority' => '0.3', 'lastmod' => $p->updated_at,
        ]));

        return $this->xml(view('sitemap.urls', ['urls' => $urls])->render());
    }

    public function categories()
    {
        $urls = Category::query()->active()->get()->map(fn (Category $c) => [
            'loc' => $c->url(), 'changefreq' => 'daily', 'priority' => '0.8', 'lastmod' => $c->updated_at,
        ]);

        return $this->xml(view('sitemap.urls', ['urls' => $urls])->render());
    }

    public function movies(int $page)
    {
        $xml = Cache::remember("sitemap:movies:{$page}", now()->addHour(), function () use ($page) {
            $movies = Movie::query()->published()->with(['episodes' => fn ($q) => $q->where('is_published', true)])
                ->orderBy('id')->skip(($page - 1) * self::PER_FILE)->take(self::PER_FILE)->get();
            abort_if($movies->isEmpty() && $page > 1, 404);

            $urls = collect();
            foreach ($movies as $m) {
                $urls->push(['loc' => $m->url(), 'changefreq' => 'weekly', 'priority' => '0.7', 'lastmod' => $m->updated_at,
                    'image' => $m->poster ? ['loc' => $m->posterUrl(), 'title' => $m->title] : null]);
                foreach ($m->episodes as $e) {
                    $e->setRelation('movie', $m);
                    $urls->push(['loc' => $e->url(), 'changefreq' => 'monthly', 'priority' => '0.6', 'lastmod' => $e->updated_at]);
                }
            }

            return view('sitemap.urls', ['urls' => $urls])->render();
        });

        return $this->xml($xml);
    }

    public function robots()
    {
        // The admin path is deliberately NOT listed here (it would reveal it); admin
        // responses carry "X-Robots-Tag: noindex" instead.
        $lines = app()->isProduction() || config('app.env') === 'testing'
            ? ['User-agent: *', 'Allow: /', 'Disallow: /search', 'Disallow: /unsubscribe/', '', 'Sitemap: '.route('sitemap.index')]
            : ['User-agent: *', 'Disallow: /', '# Non-production environment: indexing disabled.'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function feed()
    {
        $movies = Movie::query()->published()->latest('published_at')->latest('id')->take(30)->get();

        return response()->view('sitemap.feed', ['movies' => $movies, 'site' => Setting::allCached()])
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    private function xml(string $xml)
    {
        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'X-Robots-Tag' => 'noindex']);
    }
}
