<?php

namespace App\Services;

use App\Jobs\ImportCatalogItem;
use App\Models\CrawlPage;
use App\Models\CrawlRun;
use App\Models\ImportLog;
use App\Models\Movie;
use App\Support\SafeHttp;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Crawls one website to find its film and series pages.
 *
 * It starts from the address the admin typed and the title pages in the site's sitemap, then
 * follows the links on every page it visits, up to max_depth clicks away from the start page and
 * max_pages pages in all. It stays on the same site, obeys robots.txt and waits between requests.
 * Each film or series page found becomes a draft through ImportCatalogItem: only its facts are
 * kept (never its text, images or video links).
 */
class SiteCrawler
{
    /** A frontier larger than this many times max_pages stops growing: the rest would never be visited. */
    private const FRONTIER_FACTOR = 5;

    public function __construct(private ContentImporter $importer) {}

    /** @param array{movie_category?: ?int, series_category?: ?int, ai_text?: bool, ai_image?: bool} $options */
    public function start(string $url, int $maxDepth, int $maxPages, array $options, ?int $userId): CrawlRun
    {
        $url = ContentImporter::normalizeUrl($url);
        SafeHttp::assertPublicUrl($url);
        if (CrawlRun::query()->where('status', 'running')->exists()) {
            throw new RuntimeException('A crawl is already running. Stop it first, or wait for it to finish.');
        }

        $run = CrawlRun::create([
            'start_url' => $url, 'host' => (string) parse_url($url, PHP_URL_HOST), 'status' => 'running',
            'max_depth' => $maxDepth, 'max_pages' => $maxPages, 'options' => $options, 'user_id' => $userId,
            'message' => 'Starting: reading the sitemap and the start page.',
        ]);
        $this->enqueue($run, [$url], 0);

        return $run;
    }

    /**
     * Visit up to $batch waiting pages, for at most $seconds. Returns true when there is more to do.
     */
    public function step(CrawlRun $run, int $batch = 30, int $seconds = 150): bool
    {
        if (! $run->isRunning()) {
            return false;
        }
        if (! $run->seeded) {
            $this->seedFromSitemap($run);
        }

        $deadline = microtime(true) + $seconds;
        for ($done = 0; $done < $batch && microtime(true) < $deadline; $done++) {
            $run->refresh();
            if (! $run->isRunning()) {
                return false; // stopped from the admin
            }
            if ($run->pages_visited >= $run->max_pages) {
                return $this->finish($run, "Reached the limit of {$run->max_pages} pages.");
            }
            $page = $run->pages()->where('status', 'pending')->orderBy('depth')->orderBy('id')->first();
            if (! $page) {
                return $this->finish($run, 'Done: every link within reach was visited.');
            }

            $this->visit($run, $page);
            $run->touch();
            if ($delay = (int) config('site.crawl_delay_ms', 1000)) {
                usleep($delay * 1000);
            }
        }

        return true;
    }

    private function visit(CrawlRun $run, CrawlPage $page): void
    {
        if (! $this->importer->allowedByRobots($page->url)) {
            $page->update(['status' => 'skipped']);

            return;
        }

        try {
            $response = SafeHttp::get($page->url);
        } catch (Throwable) {
            $page->update(['status' => 'failed']);

            return;
        }
        $run->increment('pages_visited');

        $finalUrl = ContentImporter::normalizeUrl($response['url']);
        if (! str_contains($response['content_type'], 'html') || ! ContentImporter::sameSite((string) parse_url($finalUrl, PHP_URL_HOST), $run->host)) {
            $page->update(['status' => 'skipped']);

            return;
        }

        $status = 'visited';
        $facts = $this->importer->extract($response['body'], $finalUrl);
        if ($facts['title'] && ($kind = $this->importer->titleKind($facts, $finalUrl))) {
            $facts['type'] = $kind;
            if ($this->queueImport($run, ContentImporter::titleUrl($page->url), $facts)) {
                $run->increment('titles_found');
                $run->update(['message' => 'Found: '.Str::limit($facts['title'], 120)]);
            }
            $status = 'title';
        }

        if ($page->depth < $run->max_depth) {
            $this->enqueue($run, $this->importer->pageLinks($response['body'], $finalUrl), $page->depth + 1);
        }
        $page->update(['status' => $status]);
    }

    /** Hand a title page to the import job, unless it is already imported or waiting. */
    private function queueImport(CrawlRun $run, string $url, array $facts): bool
    {
        // The same film under another address: some sites list one title twice, under its English
        // and its French name. Same Arabic title, type and year is taken as the same title.
        $sameTitle = $facts['year'] && Movie::query()->where('type', $facts['type'])
            ->where('title', mb_substr($facts['title'], 0, 250))->where('year', $facts['year'])->exists();
        if ($sameTitle || Movie::query()->where('source_url', $url)->exists()
            || ImportLog::query()->where('url', $url)->whereIn('status', ['queued', 'processing'])->exists()) {
            return false;
        }

        $options = $run->options ?? [];
        $log = ImportLog::create(['url' => mb_substr($url, 0, 1000), 'status' => 'queued',
            'message' => 'Found by the crawl of '.$run->host.'.', 'user_id' => $run->user_id]);
        // Films and series can each go into their own category (e.g. "Arabic films", "Tunisian series").
        $category = $options[$facts['type'] === 'series' ? 'series_category' : 'movie_category'] ?? null;
        ImportCatalogItem::dispatch($log->id, $category ? [(int) $category] : [], (bool) ($options['ai_text'] ?? false),
            (bool) ($options['ai_image'] ?? false), $facts);

        return true;
    }

    /** Title pages listed in the sitemap are crawled first: often the whole catalogue is there. */
    private function seedFromSitemap(CrawlRun $run): void
    {
        try {
            $urls = $this->importer->sitemapUrls($run->start_url, $run->max_pages * self::FRONTIER_FACTOR);
            $titles = array_filter($urls, fn ($u) => $this->importer->urlKind($u) !== null);
            $this->enqueue($run, array_map(ContentImporter::normalizeUrl(...), $titles), min(1, $run->max_depth));
            $message = count($titles).' title pages found in the sitemap; following links from '.$run->host.'.';
        } catch (Throwable) {
            $message = 'No sitemap found; following links from '.$run->host.'.';
        }
        $run->update(['seeded' => true, 'message' => $message]);
    }

    /** @param list<string> $urls */
    private function enqueue(CrawlRun $run, array $urls, int $depth): void
    {
        $room = $run->max_pages * self::FRONTIER_FACTOR - $run->pages()->count();
        $rows = [];
        foreach (array_unique(array_filter($urls)) as $url) {
            if (count($rows) >= $room || mb_strlen($url) > 1000) {
                break;
            }
            $rows[] = ['crawl_run_id' => $run->id, 'url' => $url, 'url_hash' => sha1($url), 'depth' => $depth,
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            CrawlPage::query()->insertOrIgnore($chunk);
        }
    }

    private function finish(CrawlRun $run, string $message): bool
    {
        $run->update(['status' => 'finished', 'message' => $message, 'finished_at' => now()]);

        return false;
    }
}
