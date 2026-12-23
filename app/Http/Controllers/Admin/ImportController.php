<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\CrawlSite;
use App\Jobs\WriteDraftWithAi;
use App\Models\Category;
use App\Models\CrawlRun;
use App\Models\ImportLog;
use App\Models\Movie;
use App\Services\Ai\DraftWriter;
use App\Services\ContentImporter;
use App\Services\SiteCrawler;
use App\Support\AiSettings;
use App\Support\SafeHttp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'crawl' => CrawlRun::query()->latest('id')->first(),
            'pending' => ImportLog::query()->whereIn('status', ['queued', 'processing'])->count(),
            'aiReady' => DraftWriter::ready(),
            'drafts' => $this->draftCounts(),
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

    /**
     * Crawl a whole website: visit its pages and their links, find the film and series pages and
     * import each one as a draft. The crawl runs in the background in batches (CrawlSite).
     */
    public function crawl(Request $request, SiteCrawler $crawler)
    {
        $data = $request->validate([
            'site_url' => ['required', 'url', 'max:1000'],
            'max_depth' => ['required', 'integer', 'between:1,5'],
            'max_pages' => ['required', 'integer', 'between:20,10000'],
            'movie_category' => ['nullable', 'integer', 'exists:categories,id'],
            'series_category' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $aiText = $request->boolean('ai_text');
        $aiImage = $request->boolean('ai_image');
        if ($aiText && AiSettings::secretSource('claude_key') === null) {
            return back()->withInput()->with('error', 'Add your Claude API key in AI content first, or untick "Write original text with Claude".');
        }
        $keyName = AiSettings::get('ai_image_provider') === 'higgsfield' ? 'higgsfield_key' : 'gemini_key';
        if ($aiImage && AiSettings::secretSource($keyName) === null) {
            return back()->withInput()->with('error', 'Add your image provider key in AI content first, or untick "Generate a new poster".');
        }

        try {
            $run = $crawler->start($data['site_url'], (int) $data['max_depth'], (int) $data['max_pages'], [
                'movie_category' => isset($data['movie_category']) ? (int) $data['movie_category'] : null,
                'series_category' => isset($data['series_category']) ? (int) $data['series_category'] : null,
                'ai_text' => $aiText, 'ai_image' => $aiImage,
            ], $request->user()->id);
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['site_url' => $e->getMessage()]);
        }
        CrawlSite::dispatch($run->id);

        return redirect()->route('admin.import.index')->with('success',
            "Crawling {$run->host}. Film and series pages are saved as drafts as they are found; this page shows the progress.");
    }

    /** Live progress of a crawl, read by the import page every few seconds. */
    public function crawlStatus(CrawlRun $run)
    {
        return response()->json($run->progress() + [
            'pending_imports' => ImportLog::query()->whereIn('status', ['queued', 'processing'])->count(),
        ]);
    }

    public function crawlStop(CrawlRun $run)
    {
        if ($run->isRunning()) {
            $run->update(['status' => 'stopped', 'message' => 'Stopped by '.auth()->user()->name.'.', 'finished_at' => now()]);
        }

        return back()->with('success', 'The crawl is stopped. Titles already found keep importing; cancel them below if you want.');
    }

    /** Start the batches again after the queue worker stopped mid-crawl (e.g. a deploy). */
    public function crawlResume(CrawlRun $run)
    {
        if ($run->isRunning()) {
            $run->touch();
            CrawlSite::dispatch($run->id);
        }

        return back()->with('success', 'The crawl continues where it stopped.');
    }

    /** Stop the titles that have not started yet. */
    /** Queue AI text and/or posters for unpublished drafts that have none yet. */
    public function aiFill(Request $request)
    {
        $data = $request->validate([
            'ai_text' => ['nullable', 'boolean'],
            'ai_image' => ['nullable', 'boolean'],
            'limit' => ['required', 'integer', 'min:1', 'max:2000'],
        ]);
        $text = (bool) ($data['ai_text'] ?? false);
        $image = (bool) ($data['ai_image'] ?? false);
        $ready = DraftWriter::ready();

        if (! $text && ! $image) {
            return back()->with('error', 'Choose the text, the posters or both.');
        }
        if (($text && ! $ready['text']) || ($image && ! $ready['image'])) {
            return back()->with('error', 'Save the API key for what you chose in AI content first.');
        }

        $ids = Movie::query()->where('is_published', false)
            ->where(function ($q) use ($text, $image) {
                if ($text) {
                    $q->orWhereNull('description')->orWhere('description', '');
                }
                if ($image) {
                    $q->orWhereNull('poster')->orWhere('poster', '');
                }
            })
            ->orderBy('id')->limit($data['limit'])->pluck('id');

        foreach ($ids as $id) {
            WriteDraftWithAi::dispatch($id, $text, $image, $request->user()->id);
        }

        return back()->with('success', $ids->isEmpty()
            ? 'Every draft already has what you chose.'
            : "Writing {$ids->count()} draft(s) in the background. Each takes about a minute: the counts below go down as they finish.");
    }

    /** @return array{no_text:int,no_poster:int,writing:int} */
    private function draftCounts(): array
    {
        $drafts = Movie::query()->where('is_published', false);

        return [
            'no_text' => (clone $drafts)->where(fn ($q) => $q->whereNull('description')->orWhere('description', ''))->count(),
            'no_poster' => (clone $drafts)->where(fn ($q) => $q->whereNull('poster')->orWhere('poster', ''))->count(),
            'writing' => (int) rescue(fn () => DB::table('jobs')->where('payload', 'like', '%WriteDraftWithAi%')->count(), 0, report: false),
        ];
    }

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
