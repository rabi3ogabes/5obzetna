<?php

namespace App\Services\Ai;

use App\Models\AiGeneration;
use App\Models\Movie;
use App\Support\AiSettings;
use Illuminate\Support\Str;

/**
 * Writes a film or series draft's text and draws its poster with AI, from its facts only.
 *
 * Claude writes an original Arabic description and SEO fields from the title, year, people and
 * genres; it is told not to invent plot details. The image provider draws a new poster. The caller
 * saves the movie: this only fills its fields, and logs each request in AiGeneration.
 */
class DraftWriter
{
    public function __construct(private ClaudeWriter $claude) {}

    /** Whether the AI text, and the AI posters, can run: turned on, with their key saved. */
    public static function ready(): array
    {
        return [
            'text' => AiSettings::enabled('ai_text_enabled') && AiSettings::secretSource('claude_key') !== null,
            'image' => AiSettings::enabled('ai_image_enabled') && AiSettings::secretSource(
                AiSettings::get('ai_image_provider') === 'higgsfield' ? 'higgsfield_key' : 'gemini_key') !== null,
        ];
    }

    /**
     * @param  list<string>  $genres
     * @return list<string> what could not be done, and why
     */
    public function fill(Movie $movie, bool $text, bool $image, ?int $userId, array $genres = []): array
    {
        $notes = [];
        $fields = [];

        if ($text) {
            if (! AiSettings::enabled('ai_text_enabled')) {
                $notes[] = 'text not written: AI text is turned off';
            } else {
                $started = microtime(true);
                try {
                    $fields = $this->claude->write('movie', $this->context($movie, $genres));
                    $movie->fill(array_intersect_key($fields, array_flip(['excerpt', 'description', 'meta_title', 'meta_description', 'focus_keyword'])));
                    $this->log($userId, 'claude', $this->claude->model(), $movie->title, $started, null, $this->claude->usage ?? []);
                } catch (AiException $e) {
                    $notes[] = 'text not written: '.$e->getMessage();
                    $this->log($userId, 'claude', $this->claude->model(), $movie->title, $started, $e->getMessage());
                }
            }
        }

        if ($image) {
            if (! AiSettings::enabled('ai_image_enabled')) {
                $notes[] = 'poster not made: AI images are turned off';
            } else {
                $generator = app(AiSettings::get('ai_image_provider') === 'higgsfield' ? HiggsfieldImage::class : NanoBananaImage::class);
                $started = microtime(true);
                try {
                    $movie->poster = ImageDrafts::storeFinal($generator->generate($this->posterPrompt($movie, $fields), '2:3'), 'posters');
                    $this->log($userId, $generator->provider(), $generator->model(), $movie->title, $started, null, [], 'poster');
                } catch (AiException $e) {
                    $notes[] = 'poster not made: '.$e->getMessage();
                    $this->log($userId, $generator->provider(), $generator->model(), $movie->title, $started, $e->getMessage(), [], 'poster');
                }
            }
        }

        return $notes;
    }

    /** @return array<string,string> the facts, named as the movie form names them */
    private function context(Movie $movie, array $genres): array
    {
        return array_filter([
            'title' => $movie->title,
            'original_title' => (string) $movie->original_title,
            'type' => $movie->type,
            'year' => (string) $movie->year,
            'duration' => $movie->duration ? $movie->duration.' min' : '',
            'language' => (string) $movie->language,
            'country' => (string) $movie->country,
            'director' => (string) $movie->director,
            'cast' => (string) $movie->cast,
            'categories' => implode(', ', $genres),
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

    private function log(?int $userId, string $provider, string $model, string $subject, float $started, ?string $error = null, array $usage = [], string $target = 'movie'): void
    {
        AiGeneration::create([
            'user_id' => $userId,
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
