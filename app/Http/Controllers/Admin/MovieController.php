<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesImages;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Movie;
use App\Services\SeoAuditService;
use App\Support\HtmlSanitizer;
use App\Support\Slug;
use App\Support\VideoSource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class MovieController extends Controller
{
    use HandlesImages;

    public function index(Request $request)
    {
        $movies = Movie::query()
            ->with(['categories:id,name', 'seoAudit:id,auditable_id,auditable_type,score'])
            ->withCount('episodes')
            ->when($request->query('q'), fn ($q, $term) => $q->where('title', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->when($request->query('type'), fn ($q, $type) => $q->where('type', $type))
            ->when($request->query('status') === 'draft', fn ($q) => $q->where('is_published', false))
            ->when($request->query('status') === 'published', fn ($q) => $q->where('is_published', true))
            ->when($request->query('category'), fn ($q, $id) => $q->whereHas('categories', fn ($c) => $c->whereKey($id)))
            ->latest('id')
            ->paginate(25)->withQueryString();

        return view('admin.movies.index', ['movies' => $movies, 'categories' => Category::query()->active()->get()]);
    }

    public function create()
    {
        return view('admin.movies.form', ['movie' => new Movie(['is_published' => true, 'type' => 'movie']), 'categories' => Category::query()->active()->get()]);
    }

    public function store(Request $request, SeoAuditService $audits)
    {
        $movie = new Movie;
        $this->save($request, $movie);
        $audits->auditModel($movie);

        return redirect()->route('admin.movies.edit', $movie)->with('success', 'Saved. SEO score updated below.');
    }

    public function edit(Movie $movie)
    {
        $movie->load(['categories', 'episodes', 'seoAudit']);

        return view('admin.movies.form', ['movie' => $movie, 'categories' => Category::query()->active()->get()]);
    }

    public function update(Request $request, Movie $movie, SeoAuditService $audits)
    {
        $this->save($request, $movie);
        $audits->auditModel($movie);

        return redirect()->route('admin.movies.edit', $movie)->with('success', 'Saved. SEO score updated below.');
    }

    public function destroy(Movie $movie)
    {
        $this->deleteImage($movie->poster);
        $this->deleteImage($movie->backdrop);
        $movie->seoAudit()->delete();
        $movie->delete();
        Cache::forget('home:data');

        return redirect()->route('admin.movies.index')->with('success', 'Deleted.');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer'],
            'action' => ['required', 'in:publish,unpublish,feature,unfeature,delete'],
        ]);
        $query = Movie::query()->whereIn('id', $data['ids']);

        match ($data['action']) {
            'publish' => $query->update(['is_published' => true, 'published_at' => now()]),
            'unpublish' => $query->update(['is_published' => false]),
            'feature' => $query->update(['is_featured' => true]),
            'unfeature' => $query->update(['is_featured' => false]),
            'delete' => $query->get()->each(function (Movie $m) {
                $this->deleteImage($m->poster);
                $this->deleteImage($m->backdrop);
                $m->seoAudit()->delete();
                $m->delete();
            }),
        };
        Cache::forget('home:data');

        return back()->with('success', count($data['ids']).' item(s) updated.');
    }

    private function save(Request $request, Movie $movie): void
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Movie::TYPES))],
            'title' => ['required', 'string', 'max:250'],
            'original_title' => ['nullable', 'string', 'max:250'],
            'slug' => ['nullable', 'string', 'max:120'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'year' => ['nullable', 'integer', 'min:1900', 'max:'.(date('Y') + 3)],
            'duration' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'quality' => ['nullable', Rule::in(Movie::QUALITIES)],
            'rating' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'language' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:80'],
            'director' => ['nullable', 'string', 'max:250'],
            'cast' => ['nullable', 'string', 'max:1000'],
            'trailer_url' => ['nullable', 'url:https', 'max:500', function ($attr, $value, $fail) {
                if (! VideoSource::hostAllowed($value)) {
                    $fail('This trailer host is not allowed. Use YouTube/Vimeo/Dailymotion, a direct https .mp4 file, or add the host in Settings → Allowed embed hosts.');
                }
            }],
            'video_url' => ['nullable', 'url', 'max:1000', function ($attr, $value, $fail) {
                if (! VideoSource::hostAllowed($value)) {
                    $fail('This video host is not allowed. Use YouTube/Vimeo/Dailymotion, a direct https .mp4/.m3u8 file, or add the host in Settings → Allowed embed hosts.');
                }
            }],
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'focus_keyword' => ['nullable', 'string', 'max:80'],
            'is_featured' => ['boolean'],
            'is_published' => ['boolean'],
            'published_at' => ['nullable', 'date'],
            'categories' => ['array'],
            'categories.*' => ['integer', 'exists:categories,id'],
            'poster' => $this->imageRule(),
            'backdrop' => $this->imageRule(),
        ]);

        $wasPublished = $movie->is_published;
        $movie->fill(collect($data)->except(['poster', 'backdrop', 'categories', 'slug'])->all());
        $movie->description = HtmlSanitizer::clean($data['description'] ?? '');
        $movie->is_featured = $request->boolean('is_featured');
        $movie->is_published = $request->boolean('is_published');
        $movie->slug = Slug::unique(($data['slug'] ?? null) ?: $data['title'], Movie::query(), $movie->id);
        if ($movie->is_published && ! $wasPublished && ! $movie->published_at) {
            $movie->published_at = now();
        }
        $movie->poster = $this->storeImage($request, 'poster', 'posters', $movie->poster);
        $movie->backdrop = $this->storeImage($request, 'backdrop', 'backdrops', $movie->backdrop);
        $movie->save();
        $movie->categories()->sync($data['categories'] ?? []);

        Cache::forget('home:data');
        Cache::forget('sitemap:index');
    }
}
