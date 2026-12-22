<?php

namespace App\Http\Controllers;

use App\Models\Movie;
use App\Support\Seo;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index(Request $request, Seo $seo)
    {
        $q = $this->term($request);
        $movies = $q === '' ? null : $this->query($q)->paginate(config('site.per_page'))->withQueryString();

        // Search result pages are thin/duplicate content: keep them out of the index.
        $seo->set(['title' => $q ? __('Search results for: :q', ['q' => $q]) : __('Search')])->noindex();

        return view('front.search', compact('q', 'movies'));
    }

    public function suggest(Request $request)
    {
        $q = $this->term($request);
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $items = $this->query($q)->take(8)->get()->map(fn (Movie $m) => [
            'title' => $m->title,
            'year' => $m->year,
            'url' => $m->url(),
            'poster' => $m->posterUrl(),
        ]);

        return response()->json($items)->header('Cache-Control', 'public, max-age=60');
    }

    private function term(Request $request): string
    {
        return mb_substr(trim((string) $request->query('q')), 0, 80);
    }

    private function query(string $q)
    {
        $like = '%'.addcslashes($q, '%_\\').'%';

        return Movie::query()->published()
            ->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('original_title', 'like', $like)->orWhere('cast', 'like', $like))
            ->orderByRaw('CASE WHEN title LIKE ? THEN 0 ELSE 1 END', [addcslashes($q, '%_\\').'%'])
            ->orderByDesc('views');
    }
}
