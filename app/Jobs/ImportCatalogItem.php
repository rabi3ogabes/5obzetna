<?php

namespace App\Jobs;

use App\Models\ImportLog;
use App\Models\Movie;
use App\Services\Ai\DraftWriter;
use App\Services\ContentImporter;
use App\Services\RobotsBlocked;
use App\Services\SeoAuditService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Catalogue import of one title page, run by the queue worker.
 *
 * Only the facts are taken from the source page (title, year, type, genres, cast, director,
 * running time). Its text, poster and video links are never copied: Claude writes an original
 * Arabic description and SEO fields from the facts, and the image provider draws a new poster.
 * The result is always an unpublished draft for the admin to review.
 */
class ImportCatalogItem implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Claude can take a few minutes and an image up to a few more. */
    public int $timeout = 600;

    public int $tries = 1;

    /**
     * @param  list<int>  $categoryIds
     * @param  array<string,mixed>|null  $facts  already read by the crawler, so the page is not fetched twice
     */
    public function __construct(
        public int $logId,
        public array $categoryIds = [],
        public bool $aiText = true,
        public bool $aiImage = true,
        public ?array $facts = null,
    ) {}

    public function handle(ContentImporter $importer, DraftWriter $writer, SeoAuditService $seo): void
    {
        $log = ImportLog::query()->find($this->logId);
        if (! $log || $log->status !== 'queued') {
            return; // cancelled, or already handled
        }
        $log->update(['status' => 'processing', 'message' => null]);

        if ($existing = Movie::query()->where('source_url', $log->url)->first()) {
            $log->update(['status' => 'skipped', 'message' => 'Already imported.', 'movie_id' => $existing->id]);

            return;
        }

        try {
            $facts = $this->facts ?? $importer->fetchFacts($log->url);
        } catch (RobotsBlocked $e) {
            $log->update(['status' => 'skipped', 'message' => $e->getMessage()]);

            return;
        }

        $movie = $importer->createDraft($log->url, $facts, $this->categoryIds);
        $notes = $writer->fill($movie, $this->aiText, $this->aiImage, $log->user_id, $facts['genres'] ?? []);

        $movie->save();
        rescue(fn () => $seo->auditModel($movie), report: false);

        $log->update([
            'status' => 'imported',
            'movie_id' => $movie->id,
            'message' => Str::limit('Draft created: '.$movie->title.($notes ? ' — '.implode('; ', $notes) : ''), 900),
        ]);
    }

    public function failed(Throwable $e): void
    {
        // The worker was stopped mid-import (a deploy or restart): try the title again.
        if ($e instanceof MaxAttemptsExceededException) {
            if (ImportLog::query()->whereKey($this->logId)->whereIn('status', ['queued', 'processing'])->update(['status' => 'queued'])) {
                self::dispatch($this->logId, $this->categoryIds, $this->aiText, $this->aiImage, $this->facts);
            }

            return;
        }

        ImportLog::query()->whereKey($this->logId)->update(['status' => 'failed', 'message' => Str::limit($e->getMessage(), 500)]);
    }
}
