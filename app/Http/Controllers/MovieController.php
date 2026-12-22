<?php

namespace App\Http\Controllers;

use App\Models\Episode;
use App\Models\Movie;
use App\Support\Seo;
use Illuminate\Http\Request;

class MovieController extends Controller
{
    public function show(Request $request, Seo $seo, string $slug)
    {
        $movie = $this->findMovie($slug);
        $request->attributes->set('visitable', $movie);
        $episodes = $movie->isEpisodic() ? $movie->episodes()->where('is_published', true)->get()->each->setRelation('movie', $movie) : collect();

        $this->describe($seo, $movie);
        $seo->schema($this->movieSchema($movie, $episodes));

        return view('front.movie', [
            'movie' => $movie,
            'episodes' => $episodes,
            'current' => null,
            'video' => $movie->video(),
            'related' => $this->related($movie),
        ]);
    }

    public function episode(Request $request, Seo $seo, string $slug, string $episodeSlug)
    {
        $movie = $this->findMovie($slug);
        /** @var Episode $episode */
        $episode = $movie->episodes()->where('slug', $episodeSlug)->where('is_published', true)->firstOrFail();
        $episode->setRelation('movie', $movie);
        $request->attributes->set('visitable', $episode);
        $episodes = $movie->episodes()->where('is_published', true)->get()->each->setRelation('movie', $movie);

        $title = $movie->title.' - '.$episode->label();
        $seo->set([
            'title' => $title,
            'description' => $episode->description ?: __('Watch :title online in high quality.', ['title' => $title]).' '.$movie->summary(100),
            'canonical' => $episode->url(),
            'image' => $episode->thumbnailUrl(),
            'type' => 'video.episode',
        ]);
        $this->crumbs($seo, $movie);
        $seo->breadcrumb($episode->label(), $episode->url());
        $seo->schema(array_filter([
            '@type' => 'TVEpisode',
            'name' => $episode->title ?: $episode->label(),
            'episodeNumber' => $episode->number,
            'url' => $episode->url(),
            'image' => $episode->thumbnailUrl(),
            'description' => $episode->description,
            'datePublished' => $episode->aired_at?->toDateString(),
            'partOfSeason' => ['@type' => 'TVSeason', 'seasonNumber' => $episode->season],
            'partOfSeries' => ['@type' => 'TVSeries', 'name' => $movie->title, 'url' => $movie->url()],
        ]));

        $index = $episodes->search(fn ($e) => $e->id === $episode->id);

        return view('front.movie', [
            'movie' => $movie,
            'episodes' => $episodes,
            'current' => $episode,
            'video' => $episode->video() ?? $movie->video(),
            'prevEpisode' => $index > 0 ? $episodes[$index - 1] : null,
            'nextEpisode' => $episodes[$index + 1] ?? null,
            'related' => $this->related($movie),
        ]);
    }

    private function findMovie(string $slug): Movie
    {
        return Movie::query()->published()->where('slug', $slug)->with('categories')->firstOrFail();
    }

    private function related(Movie $movie)
    {
        $ids = $movie->categories->pluck('id');

        return Movie::query()->published()->whereKeyNot($movie->id)
            ->when($ids->isNotEmpty(), fn ($q) => $q->whereHas('categories', fn ($c) => $c->whereIn('categories.id', $ids)))
            ->orderByDesc('views')->take(12)->get();
    }

    private function describe(Seo $seo, Movie $movie): void
    {
        $default = $movie->title.($movie->year ? ' ('.$movie->year.')' : '');
        $seo->set([
            'title' => $movie->meta_title ?: __('Watch :title online', ['title' => $default]),
            'description' => $movie->meta_description ?: $movie->summary(155),
            'canonical' => $movie->url(),
            'image' => $movie->backdrop ? $movie->backdropUrl() : $movie->posterUrl(),
            'type' => $movie->isEpisodic() ? 'video.tv_show' : 'video.movie',
        ]);
        $this->crumbs($seo, $movie);
    }

    private function crumbs(Seo $seo, Movie $movie): void
    {
        if ($cat = $movie->categories->first()) {
            $seo->breadcrumb($cat->name, $cat->url());
        }
        $seo->breadcrumb($movie->title, $movie->url());
    }

    private function movieSchema(Movie $movie, $episodes): array
    {
        $schema = [
            '@type' => $movie->isEpisodic() ? 'TVSeries' : 'Movie',
            'name' => $movie->title,
            'alternateName' => $movie->original_title,
            'url' => $movie->url(),
            'image' => $movie->posterUrl(),
            'description' => $movie->summary(300),
            'genre' => $movie->categories->pluck('name')->all(),
            'inLanguage' => $movie->language,
            'countryOfOrigin' => $movie->country ? ['@type' => 'Country', 'name' => $movie->country] : null,
            'datePublished' => $movie->year ? (string) $movie->year : null,
            'duration' => $movie->duration ? 'PT'.intdiv($movie->duration, 60).'H'.($movie->duration % 60).'M' : null,
            'director' => $movie->director ? ['@type' => 'Person', 'name' => $movie->director] : null,
            'actor' => array_map(fn ($n) => ['@type' => 'Person', 'name' => $n], array_slice($movie->castList(), 0, 10)) ?: null,
            'trailer' => $movie->trailer_url ? ['@type' => 'VideoObject', 'name' => $movie->title.' trailer', 'embedUrl' => $movie->trailer_url,
                'thumbnailUrl' => $movie->posterUrl(), 'uploadDate' => $movie->created_at?->toIso8601String(), 'description' => $movie->summary(150)] : null,
            'numberOfEpisodes' => $movie->isEpisodic() ? $episodes->count() : null,
        ];
        return array_filter($schema, fn ($v) => $v !== null && $v !== []);
    }
}
