<?php

namespace App\Jobs;

use App\Models\AiGeneration;
use App\Models\ImportLog;
use App\Models\Movie;
use App\Services\Ai\AiException;
use App\Services\Ai\ClaudeWriter;
use App\Services\Ai\HiggsfieldImage;
use App\Services\Ai\ImageDrafts;
use App\Services\Ai\NanoBananaImage;
use App\Services\ContentImporter;
use App\Services\RobotsBlocked;
use App\Services\SeoAuditService;
use App\Support\AiSettings;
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

    public function handle(ContentImporter $importer, ClaudeWriter $claude, SeoAuditService $seo): void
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
        $notes = [];
        $fields = [];

        if ($this->aiText) {
            if (! AiSettings::enabled('ai_text_enabled')) {
                $notes[] = 'text not written: AI text is turned off';
            } else {
                $started = microtime(true);
                try {
                    $fields = $claude->write('movie', $this->context($movie, $facts));
                    $movie->fill(array_intersect_key($fields, array_flip(['excerpt', 'description', 'meta_title', 'meta_description', 'focus_keyword'])));
                    $this->logAi($log, 'claude', $claude->model(), $movie->title, $started, null, $claude->usage ?? []);
                } catch (AiException $e) {
                    $notes[] = 'text not written: '.$e->getMessage();
                    $this->logAi($log, 'claude', $claude->model(), $movie->title, $started, $e->getMessage());
                }
            }
        }

        if ($this->aiImage) {
            if (! AiSettings::enabled('ai_image_enabled')) {
                $notes[] = 'poster not made: AI images are turned off';
            } else {
                $generator = app(AiSettings::get('ai_image_provider') === 'higgsfield' ? HiggsfieldImage::class : NanoBananaImage::class);
                $started = microtime(true);
                try {
                    $movie->poster = ImageDrafts::storeFinal($generator->generate($this->posterPrompt($movie, $fields), '2:3'), 'posters');
                    $this->logAi($log, $generator->provider(), $generator->model(), $movie->title, $started, null, [], 'poster');
                } catch (AiException $e) {
                    $notes[] = 'poster not made: '.$e->getMessage();
                    $this->logAi($log, $generator->provider(), $generator->model(), $movie->title, $started, $e->getMessage(), [], 'poster');
                }
            }
        }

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

    /** @return array<string,string> the facts, named as the movie form names them */
    private function context(Movie $movie, array $facts): array
    {
        return array_filter([
            'title' => $movie->title,
            'original_title' => (string) $movie->original_title,
            'type' => $movie->type,
            'year' => (string) $movie->year,
            'duration' => $movie->duration ? $movie->duration.' min' : '',
            'language' => (string) $movie->language,
            'director' => (string) $movie->director,
            'cast' => (string) $movie->cast,
            'categories' => implode(', ', $facts['genres'] ?? []),
            'notes' => 'Imported from a catalogue: only these facts are known. Do not invent plot details.',
        ], fn ($v) => $v !== '');
    }

    private function posterPrompt(Movie $movie, array $fields): string
    {
        $subject = trim($fields['poster_prompt'] ?? '')
            ?: 'Artwork for the '.($movie->type === 'series' ? 'TV series' : 'film').' "'.($movie->original_title ?: $movie->title).'"'
                .($movie->year ? ' ('.$movie->year.')' : '').'. '.Str::limit(strip_tags((string) $movie->excerpt), 400);

        return trim('Vertical 2:3 movie poster artwork. '.$subject.' '.AiSettings::get('ai_image_style'));
    }

    private function logAi(ImportLog $log, string $provider, string $model, string $subject, float $started, ?string $error = null, array $usage = [], string $target = 'movie'): void
    {
        AiGeneration::create([
            'user_id' => $log->user_id,
            'provider' => $provider,
            'model' => Str::limit($model, 120, ''),
            'target' => $target,
            'subject' => Str::limit($subject, 240),
            'success' => $error === null,
            'error' => $error ? Str::limit($error, 490) : null,
            'input_tokens' => $usage['input_tokens'] ?? null,
            'output_tokens' => $usage['output_tokens'] ?? null,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }
}
