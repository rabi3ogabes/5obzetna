<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ImportCatalogItem;
use App\Models\Category;
use App\Models\ImportLog;
use App\Models\Movie;
use App\Services\ContentImporter;
use App\Support\AiSettings;
use App\Support\SafeHttp;
use Illuminate\Http\Request;
use Throwable;

class ImportController extends Controller
{
    public function index()
    {
        return view('admin.import.index', [
            'logs' => ImportLog::query()->with('movie:id,title,slug')->latest()->paginate(30),
            'categories' => Category::query()->active()->get(),
            'links' => session('discovered', []),
            'listingUrl' => session('listing_url'),
            'catalog' => session('catalog'),
            'catalogUrl' => session('catalog_url'),
            'pending' => ImportLog::query()->whereIn('status', ['queued', 'processing'])->count(),
            'aiReady' => [
                'text' => AiSettings::enabled('ai_text_enabled') && AiSettings::secretSource('claude_key') !== null,
                'image' => AiSettings::enabled('ai_image_enabled') && AiSettings::secretSource(
                    AiSettings::get('ai_image_provider') === 'higgsfield' ? 'higgsfield_key' : 'gemini_key') !== null,
            ],
        ]);
    }

    /** Step 1 (optional): scan a listing page and show the links found on it. */
    public function discover(Request $request, ContentImporter $importer)
    {
        $url = $request->validate(['listing_url' => ['required', 'url', 'max:1000']])['listing_url'];

        try {
            $links = $importer->discover($url);
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['listing_url' => $e->getMessage()]);
        }

        return redirect()->route('admin.import.index')
            ->with('discovered', $links)->with('listing_url', $url)
            ->with('success', count($links).' links found. Select the ones to import.');
    }

    /** Catalogue import, step 1: list the movie and series pages in a site's sitemap. */
    public function sitemap(Request $request, ContentImporter $importer)
    {
        $url = $request->validate(['site_url' => ['required', 'url', 'max:1000']])['site_url'];

        try {
            SafeHttp::assertPublicUrl($url);
            @set_time_limit(180);
            $catalog = $importer->discoverSitemap($url);
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['site_url' => $e->getMessage()]);
        }

        $total = count($catalog['movie']) + count($catalog['series']);

        return redirect()->route('admin.import.index')
            ->with('catalog', $catalog)->with('catalog_url', $url)
            ->with($total ? 'success' : 'error', $total
                ? "Found {$total} titles in {$catalog['sitemaps']} sitemap(s): ".count($catalog['movie']).' films and '.count($catalog['series']).' series. Tick the ones to import.'
                : 'No film or series pages were found in this site\'s sitemap.');
    }

    /**
     * Catalogue import, step 2: queue the ticked titles. The queue worker imports them one by one
     * in the background, a few seconds apart, so neither the source site nor the AI providers are flooded.
     */
    public function queue(Request $request)
    {
        $data = $request->validate([
            'catalog' => ['required', 'array', 'min:1', 'max:300'],
            'catalog.*' => ['url', 'max:1000'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'exists:categories,id'],
        ], ['catalog.required' => 'Tick at least one title.', 'catalog.max' => 'Queue at most 300 titles at a time.']);

        $aiText = $request->boolean('ai_text');
        $aiImage = $request->boolean('ai_image');
        if ($aiText && AiSettings::secretSource('claude_key') === null) {
            return back()->with('error', 'Add your Claude API key in AI content first, or untick "Write original text with Claude".');
        }
        $keyName = AiSettings::get('ai_image_provider') === 'higgsfield' ? 'higgsfield_key' : 'gemini_key';
        if ($aiImage && AiSettings::secretSource($keyName) === null) {
            return back()->with('error', 'Add your image provider key in AI content first, or untick "Generate a new poster".');
        }

        $urls = collect($data['catalog'])->map(fn ($u) => trim($u))->unique();
        $done = Movie::query()->whereIn('source_url', $urls)->pluck('source_url')
            ->merge(ImportLog::query()->whereIn('url', $urls)->whereIn('status', ['queued', 'processing'])->pluck('url'))
            ->flip();

        // AI work takes a while per title; plain imports only need to be polite to the source site.
        $spacing = $aiText || $aiImage ? 20 : 5;
        $queued = 0;
        foreach ($urls as $url) {
            if ($done->has($url)) {
                continue;
            }
            try {
                SafeHttp::assertPublicUrl($url);
            } catch (Throwable) {
                continue;
            }
            $log = ImportLog::create(['url' => $url, 'status' => 'queued', 'message' => 'Waiting in the import queue.', 'user_id' => $request->user()->id]);
            ImportCatalogItem::dispatch($log->id, array_map('intval', $data['categories'] ?? []), $aiText, $aiImage)
                ->delay(now()->addSeconds($queued * $spacing));
            $queued++;
        }

        $minutes = max(1, (int) ceil($queued * ($aiText || $aiImage ? 60 : $spacing) / 60));

        return redirect()->route('admin.import.index')->with('success', $queued
            ? "Queued {$queued} title(s). They are imported in the background as drafts — roughly {$minutes} minute(s) in all. Refresh this page to follow the progress."
            : 'Nothing to queue: the ticked titles are already imported or waiting.');
    }

    /** Stop the titles that have not started yet. */
    public function cancel()
    {
        $count = ImportLog::query()->where('status', 'queued')->update(['status' => 'cancelled', 'message' => 'Cancelled before it started.']);

        return back()->with('success', "Cancelled {$count} waiting import(s).");
    }

    /** Step 2: import selected / pasted URLs as unpublished drafts. */
    public function store(Request $request, ContentImporter $importer)
    {
        $data = $request->validate([
            'urls' => ['nullable', 'string', 'max:50000'],
            'selected' => ['nullable', 'array', 'max:50'],
            'selected.*' => ['url', 'max:1000'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'exists:categories,id'],
        ]);

        $urls = collect(preg_split('/\s+/', (string) ($data['urls'] ?? '')))
            ->merge($data['selected'] ?? [])
            ->map(fn ($u) => trim($u))
            ->filter(fn ($u) => filter_var($u, FILTER_VALIDATE_URL))
            ->unique()->take(50);

        if ($urls->isEmpty()) {
            return back()->withErrors(['urls' => 'Paste at least one valid URL or select links.']);
        }

        @set_time_limit(300);
        $results = ['imported' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($urls as $url) {
            try {
                SafeHttp::assertPublicUrl($url);
            } catch (Throwable $e) {
                ImportLog::create(['url' => $url, 'status' => 'failed', 'message' => $e->getMessage(), 'user_id' => $request->user()->id]);
                $results['failed']++;

                continue;
            }
            $log = $importer->import($url, $request->user()->id, $data['categories'] ?? []);
            $results[$log->status]++;
        }

        return redirect()->route('admin.import.index')->with('success',
            "Imported {$results['imported']} draft(s), skipped {$results['skipped']}, failed {$results['failed']}. Review the drafts, rewrite the descriptions and add a licensed video source before publishing.");
    }
}
