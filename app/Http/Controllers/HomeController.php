<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Movie;
use App\Models\Setting;
use App\Support\Seo;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    public function __invoke(Seo $seo)
    {
        // Cache only IDs (Laravel 13 refuses to unserialize objects from the cache), then load all movies in one query.
        $ids = Cache::remember('home:data', now()->addMinutes(5), function () {
            $base = fn () => Movie::query()->published();

            return [
                'featured' => $base()->where('is_featured', true)->latest('published_at')->take(6)->pluck('id')->all(),
                'latest' => $base()->latest('published_at')->latest('id')->take(18)->pluck('id')->all(),
                'popular' => $base()->orderByDesc('views')->take(12)->pluck('id')->all(),
                'rows' => Category::query()->active()->where('show_on_home', true)->take(10)->get()
                    ->mapWithKeys(fn (Category $c) => [$c->id => $c->movies()->published()->latest('published_at')->take(14)->pluck('movies.id')->all()])
                    ->filter()->all(),
            ];
        });

        $all = collect($ids['featured'])->merge($ids['latest'])->merge($ids['popular'])->merge(collect($ids['rows'])->flatten())->unique();
        $movies = Movie::query()->published()->with('categories:id,name,slug')->whereIn('id', $all)->get()->keyBy('id');
        $pick = fn (array $list) => collect($list)->map(fn ($id) => $movies->get($id))->filter()->values();
        $categories = Category::query()->whereIn('id', array_keys($ids['rows']))->active()->get();

        $data = [
            'featured' => $pick($ids['featured']),
            'latest' => $pick($ids['latest']),
            'popular' => $pick($ids['popular']),
            'rows' => $categories->map(fn (Category $c) => ['category' => $c, 'movies' => $pick($ids['rows'][$c->id])])
                ->filter(fn ($row) => $row['movies']->isNotEmpty())->values(),
        ];

        if ($data['featured']->isEmpty()) {
            $data['featured'] = $data['latest']->take(5);
        }

        $siteName = Setting::get('site_name');
        $seo->set(['canonical' => route('home')])->schema([
            '@type' => 'WebSite',
            'name' => $siteName,
            'url' => route('home'),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => route('search').'?q={search_term_string}'],
                'query-input' => 'required name=search_term_string',
            ],
        ])->schema(array_filter([
            '@type' => 'Organization',
            'name' => $siteName,
            'url' => route('home'),
            'logo' => Setting::get('logo') ? Movie::mediaUrl(Setting::get('logo')) : null,
            'sameAs' => array_values(array_filter([Setting::get('facebook_url'), Setting::get('instagram_url'),
                Setting::get('youtube_url'), Setting::get('tiktok_url'), Setting::get('x_url')])),
        ]));

        return view('front.home', $data);
    }
}
