<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Movie;
use App\Services\ContentImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Tidy imported drafts after the fact: split titles that carry both names ("7 Sbaya سبع صبايا")
 * and file uncategorised films and series into a category per type. Only unpublished drafts that
 * came from an import are touched, so nothing the admin has already published or edited by hand
 * into a title with an original title changes.
 */
class TidyImports extends Command
{
    protected $signature = 'site:tidy-imports
        {--movie-category= : category (id or exact name) for imported films that have none}
        {--series-category= : category (id or exact name) for imported series that have none}
        {--dedupe : remove unpublished drafts imported twice from the same page under two spellings of its address}
        {--dry-run : show what would change without saving}';

    protected $description = 'Split bilingual titles and add categories to imported drafts';

    public function handle(): int
    {
        $categories = [];
        foreach (['movie' => 'movie-category', 'series' => 'series-category'] as $type => $option) {
            if (($value = $this->option($option)) === null) {
                continue;
            }
            $category = Category::query()->whereKey(ctype_digit($value) ? (int) $value : 0)->orWhere('name', $value)->first();
            if (! $category) {
                $this->error("No category \"{$value}\".");

                return self::FAILURE;
            }
            $categories[$type] = $category;
        }

        $dry = (bool) $this->option('dry-run');
        $removed = $this->canonicalizeSources($dry, (bool) $this->option('dedupe'));
        $renamed = $filed = 0;
        Movie::query()->whereNotNull('source_url')->where('is_published', false)->with('categories:id')
            ->chunkById(200, function ($movies) use ($categories, $dry, &$renamed, &$filed) {
                foreach ($movies as $movie) {
                    if (! $movie->original_title) {
                        [$title, $original] = ContentImporter::splitTitle($movie->title);
                        if ($original) {
                            $this->line("{$movie->id}: {$movie->title}  →  {$title}  |  {$original}");
                            $renamed++;
                            if (! $dry) {
                                $movie->update(['title' => $title, 'original_title' => $original]);
                            }
                        }
                    }
                    if (($category = $categories[$movie->type] ?? null) && $movie->categories->isEmpty()) {
                        $filed++;
                        if (! $dry) {
                            $movie->categories()->sync([$category->id]);
                        }
                    }
                }
            });

        $this->info(($dry ? 'Would remove ' : 'Removed ')."{$removed} duplicate draft(s), "
            .($dry ? 'split ' : 'split ')."{$renamed} title(s) and ".($dry ? 'file ' : 'filed ')."{$filed} draft(s) into a category.");

        return self::SUCCESS;
    }

    /**
     * Store every imported draft's source address in one spelling (see ContentImporter::normalizeUrl),
     * so the crawler recognises pages it has already imported. With $dedupe, drafts that turn out to
     * come from the same page are merged: the published one (or else the last edited) is kept, and the
     * other unpublished copies are deleted.
     */
    private function canonicalizeSources(bool $dry, bool $dedupe): int
    {
        $groups = Movie::query()->whereNotNull('source_url')->get(['id', 'title', 'source_url', 'is_published', 'poster', 'updated_at'])
            ->groupBy(fn (Movie $m) => ContentImporter::normalizeUrl($m->source_url));

        $removed = 0;
        foreach ($groups as $url => $movies) {
            $keep = $movies->sortByDesc(fn (Movie $m) => [(int) $m->is_published, $m->updated_at?->timestamp ?? 0, -$m->id])->first();
            foreach ($movies as $movie) {
                if ($movie->is($keep)) {
                    continue;
                }
                if (! $dedupe || $movie->is_published) {
                    continue 2; // leave the whole group as it is: two rows can't share one address
                }
                $this->line("{$movie->id}: duplicate of {$keep->id} ({$keep->title}) — removed");
                $removed++;
                if (! $dry) {
                    if ($movie->poster) {
                        Storage::disk('public')->delete($movie->poster);
                    }
                    $movie->delete();
                }
            }
            if (! $dry && $keep->source_url !== $url && $url !== '') {
                Movie::query()->whereKey($keep->id)->update(['source_url' => mb_substr($url, 0, 1000)]);
            }
        }

        return $removed;
    }
}
