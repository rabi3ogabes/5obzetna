<?php

namespace App\Jobs;

use App\Models\Movie;
use App\Services\Ai\DraftWriter;
use App\Services\SeoAuditService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Throwable;

/**
 * Writes the AI text and/or draws the AI poster of one unpublished draft that has none yet.
 * What a draft already has is never replaced, so pressing the button twice costs nothing more.
 */
class WriteDraftWithAi implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public int $movieId, public bool $text, public bool $image, public ?int $userId = null) {}

    public function handle(DraftWriter $writer, SeoAuditService $seo): void
    {
        $movie = Movie::query()->with('categories:id,name')->find($this->movieId);
        if (! $movie || $movie->is_published) {
            return;
        }

        $text = $this->text && blank(strip_tags((string) $movie->description));
        $image = $this->image && blank($movie->poster);
        if (! $text && ! $image) {
            return;
        }

        $writer->fill($movie, $text, $image, $this->userId, $movie->categories->pluck('name')->all());
        $movie->save();
        rescue(fn () => $seo->auditModel($movie), report: false);
    }

    public function failed(Throwable $e): void
    {
        // The worker was stopped mid-way (a deploy or restart): try this draft again.
        if ($e instanceof MaxAttemptsExceededException) {
            self::dispatch($this->movieId, $this->text, $this->image, $this->userId);
        }
    }
}
