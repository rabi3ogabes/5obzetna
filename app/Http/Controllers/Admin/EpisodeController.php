<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesImages;
use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Models\Movie;
use App\Support\Slug;
use App\Support\VideoSource;
use Illuminate\Http\Request;

class EpisodeController extends Controller
{
    use HandlesImages;

    public function create(Movie $movie)
    {
        $next = ($movie->episodes()->max('number') ?? 0) + 1;
        $season = $movie->episodes()->max('season') ?? 1;

        return view('admin.episodes.form', ['movie' => $movie, 'episode' => new Episode(['number' => $next, 'season' => $season, 'is_published' => true])]);
    }

    public function store(Request $request, Movie $movie)
    {
        $episode = new Episode(['movie_id' => $movie->id]);
        $this->save($request, $movie, $episode);

        return redirect()->route('admin.movies.edit', $movie)->with('success', 'Episode added.');
    }

    public function edit(Movie $movie, Episode $episode)
    {
        abort_unless($episode->movie_id === $movie->id, 404);

        return view('admin.episodes.form', compact('movie', 'episode'));
    }

    public function update(Request $request, Movie $movie, Episode $episode)
    {
        abort_unless($episode->movie_id === $movie->id, 404);
        $this->save($request, $movie, $episode);

        return redirect()->route('admin.movies.edit', $movie)->with('success', 'Episode saved.');
    }

    public function destroy(Movie $movie, Episode $episode)
    {
        abort_unless($episode->movie_id === $movie->id, 404);
        $this->deleteImage($episode->thumbnail);
        $episode->delete();

        return redirect()->route('admin.movies.edit', $movie)->with('success', 'Episode deleted.');
    }

    private function save(Request $request, Movie $movie, Episode $episode): void
    {
        $data = $request->validate([
            'season' => ['required', 'integer', 'min:1', 'max:100'],
            'number' => ['required', 'integer', 'min:0', 'max:5000'],
            'title' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'video_url' => ['nullable', 'url', 'max:1000', function ($attr, $value, $fail) {
                if (! VideoSource::hostAllowed($value)) {
                    $fail('This video host is not allowed (see Settings → Allowed embed hosts).');
                }
            }],
            'duration' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'aired_at' => ['nullable', 'date'],
            'is_published' => ['boolean'],
            'thumbnail' => $this->imageRule(),
        ]);

        $episode->fill(collect($data)->except('thumbnail')->all());
        $episode->description = isset($data['description']) ? strip_tags($data['description']) : null;
        $episode->is_published = $request->boolean('is_published');
        $base = ($data['season'] > 1 ? 's'.$data['season'].'-' : '').'episode-'.$data['number'];
        $episode->slug = Slug::unique($base, Episode::query()->where('movie_id', $movie->id), $episode->id);
        $episode->thumbnail = $this->storeImage($request, 'thumbnail', 'episodes', $episode->thumbnail);
        $episode->save();
        $movie->touch();
    }
}
