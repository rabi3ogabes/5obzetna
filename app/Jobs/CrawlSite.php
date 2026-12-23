<?php

namespace App\Jobs;

use App\Models\CrawlRun;
use App\Services\SiteCrawler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Str;
use Throwable;

/**
 * One batch of a website crawl. Each batch visits a few dozen pages and then queues the next one,
 * so the import jobs of the titles found run in between and a worker restart loses at most one batch.
 */
class CrawlSite implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public int $runId) {}

    public function handle(SiteCrawler $crawler): void
    {
        $run = CrawlRun::query()->find($this->runId);
        if ($run && $crawler->step($run)) {
            self::dispatch($this->runId)->delay(now()->addSeconds(2));
        }
    }

    public function failed(Throwable $e): void
    {
        // The worker was stopped mid-batch (a deploy or restart): carry on instead of giving up.
        if ($e instanceof MaxAttemptsExceededException) {
            if (CrawlRun::query()->whereKey($this->runId)->where('status', 'running')->exists()) {
                self::dispatch($this->runId);
            }

            return;
        }

        CrawlRun::query()->whereKey($this->runId)->where('status', 'running')
            ->update(['status' => 'failed', 'message' => Str::limit('Stopped by an error: '.$e->getMessage(), 490), 'finished_at' => now()]);
    }
}
