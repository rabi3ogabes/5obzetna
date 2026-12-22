<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Support\Seo;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public const SORTS = ['latest' => 'Latest', 'popular' => 'Most viewed', 'rating' => 'Top rated', 'year' => 'Release year'];

    public function show(Request $request, Seo $seo, string $slug)
    {
        $category = Category::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $request->attributes->set('visitable', $category);

        $sort = array_key_exists($request->query('sort'), self::SORTS) ? $request->query('sort') : 'latest';
        $query = $category->movies()->published();
        match ($sort) {
            'popular' => $query->orderByDesc('views'),
            'rating' => $query->orderByDesc('rating'),
            'year' => $query->orderByDesc('year'),
            default => $query->latest('published_at')->latest('movies.id'),
        };
        $movies = $query->paginate(config('site.per_page'))->withQueryString();

        if ($movies->currentPage() > 1 && $movies->isEmpty()) {
            abort(404);
        }

        $page = $movies->currentPage() > 1 ? ' - '.__('Page').' '.$movies->currentPage() : '';
        $seo->set([
            'title' => ($category->meta_title ?: $category->name).$page,
            'description' => $category->meta_description ?: ($category->description ?: __('Watch :name online in high quality.', ['name' => $category->name])),
            // Sorted variants are the same list: canonical points to the default ordering.
            'canonical' => $movies->currentPage() > 1 ? $category->url().'?page='.$movies->currentPage() : $category->url(),
            'prev' => $movies->previousPageUrl() ? preg_replace('/[?&]sort=[^&]*/', '', $movies->previousPageUrl()) : null,
            'next' => $movies->nextPageUrl() ? preg_replace('/[?&]sort=[^&]*/', '', $movies->nextPageUrl()) : null,
        ])->breadcrumb($category->name, $category->url());
        if ($sort !== 'latest') {
            $seo->noindex();
        }

        $seo->schema([
            '@type' => 'CollectionPage',
            'name' => $category->name,
            'url' => $category->url(),
            'mainEntity' => [
                '@type' => 'ItemList',
                'itemListElement' => $movies->values()->map(fn ($m, $i) => [
                    '@type' => 'ListItem', 'position' => $i + 1, 'url' => $m->url(), 'name' => $m->title,
                ])->all(),
            ],
        ]);

        return view('front.category', ['category' => $category, 'movies' => $movies, 'sort' => $sort, 'sorts' => self::SORTS]);
    }
}
