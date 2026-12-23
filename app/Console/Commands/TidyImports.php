<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Movie;
use App\Services\ContentImporter;
use Illuminate\Console\Command;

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

        $this->info(($dry ? 'Would split ' : 'Split ')."{$renamed} title(s) and ".($dry ? 'file ' : 'filed ')."{$filed} draft(s) into a category.");

        return self::SUCCESS;
    }
}
