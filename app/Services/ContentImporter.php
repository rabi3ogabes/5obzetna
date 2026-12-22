<?php

namespace App\Services;

use App\Models\Category;
use App\Models\ImportLog;
use App\Models\Movie;
use App\Support\SafeHttp;
use App\Support\Slug;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Imports the public metadata of a movie/series page from another website
 * (title, description, poster, year, genres…) as an UNPUBLISHED draft so the
 * admin can review it, rewrite the text (unique content ranks better) and add a
 * video source they are licensed to use. Video streams are never copied.
 *
 * Respects robots.txt and uses SSRF-safe HTTP.
 */
class ContentImporter
{
    public function import(string $url, ?int $userId = null, array $categoryIds = []): ImportLog
    {
        $url = trim($url);
        $log = fn (string $status, string $message, ?Movie $movie = null) => ImportLog::create([
            'url' => mb_substr($url, 0, 1000), 'status' => $status, 'message' => $message,
            'movie_id' => $movie?->id, 'user_id' => $userId,
        ]);

        try {
            if ($existing = Movie::query()->where('source_url', $url)->first()) {
                return $log('skipped', 'Already imported.', $existing);
            }
            if (! $this->allowedByRobots($url)) {
                return $log('skipped', 'Blocked by the site\'s robots.txt.');
            }

            $page = SafeHttp::get($url);
            if (! str_contains($page['content_type'], 'html')) {
                throw new RuntimeException('URL is not an HTML page.');
            }

            $data = $this->extract($page['body'], $page['url']);
            if (! $data['title']) {
                throw new RuntimeException('No title found on the page.');
            }

            $movie = new Movie([
                'type' => $data['type'],
                'title' => Str::limit($data['title'], 250, ''),
                'slug' => Slug::unique($data['title'], Movie::query()),
                'description' => $data['description'],
                'excerpt' => Str::limit((string) $data['description'], 300),
                'year' => $data['year'],
                'duration' => $data['duration'],
                'rating' => $data['rating'],
                'director' => $data['director'],
                'cast' => $data['cast'],
                'language' => $data['language'],
                'is_published' => false,
                'source_url' => mb_substr($url, 0, 1000),
            ]);

            if ($data['image']) {
                $movie->poster = $this->downloadImage($data['image']);
            }
            $movie->save();

            $ids = $categoryIds;
            if ($data['genres']) {
                $ids = array_merge($ids, Category::query()->whereIn('name', $data['genres'])->pluck('id')->all());
            }
            $movie->categories()->sync(array_unique($ids));

            return $log('imported', 'Draft created: '.$movie->title, $movie);
        } catch (Throwable $e) {
            return $log('failed', Str::limit($e->getMessage(), 500));
        }
    }

    /**
     * Find links on a listing page that look like content pages on the same site.
     *
     * @return list<array{url:string,text:string,imported:bool}>
     */
    public function discover(string $url, int $limit = 60): array
    {
        if (! $this->allowedByRobots($url)) {
            throw new RuntimeException('This page is blocked by the site\'s robots.txt.');
        }
        $page = SafeHttp::get($url);
        $host = parse_url($page['url'], PHP_URL_HOST);
        $x = $this->xpath($page['body']);

        $links = [];
        foreach ($x->query('//a[@href]') as $a) {
            $href = SafeHttp::absolute($a->getAttribute('href'), $page['url']);
            $href = preg_replace('/#.*$/', '', $href);
            $parts = parse_url($href);
            if (($parts['host'] ?? null) !== $host || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
                continue;
            }
            $path = rawurldecode($parts['path'] ?? '/');
            // Skip navigation, taxonomy, pagination, assets and account pages.
            if ($path === '/' || preg_match('~/(page|tag|category|categories|genre|search|login|register|contact|about|privacy|terms|feed|wp-|cdn-cgi)(/|$)|\.(jpe?g|png|gif|webp|css|js|xml|pdf)$~i', $path)) {
                continue;
            }
            if (substr_count(trim($path, '/'), '/') > 3) {
                continue;
            }
            $text = trim(preg_replace('/\s+/u', ' ', $a->textContent)) ?: trim($a->getAttribute('title'));
            if (! $text) {
                $img = $x->query('.//img', $a)->item(0);
                $text = $img instanceof \DOMElement ? trim($img->getAttribute('alt')) : '';
            }
            $links[$href] ??= ['url' => $href, 'text' => Str::limit($text ?: $path, 90), 'imported' => false];
            if (count($links) >= $limit) {
                break;
            }
        }

        $imported = Movie::query()->whereIn('source_url', array_keys($links))->pluck('source_url')->flip();
        foreach ($links as $k => $link) {
            $links[$k]['imported'] = $imported->has($k);
        }

        return array_values($links);
    }

    /** @return array<string,mixed> */
    public function extract(string $html, string $url): array
    {
        $x = $this->xpath($html);
        $meta = fn (string $q) => ($n = $x->query($q)->item(0)) instanceof \DOMElement ? trim($n->getAttribute('content')) : '';

        $data = ['type' => 'movie', 'title' => null, 'description' => null, 'image' => null, 'year' => null,
            'duration' => null, 'rating' => null, 'director' => null, 'cast' => null, 'language' => null, 'genres' => []];

        // 1) schema.org JSON-LD is the most reliable source.
        foreach ($x->query('//script[@type="application/ld+json"]') as $node) {
            $json = json_decode(trim($node->textContent), true);
            if (! is_array($json)) {
                continue;
            }
            $items = isset($json['@graph']) ? $json['@graph'] : (array_is_list($json) ? $json : [$json]);
            foreach ($items as $item) {
                $type = is_array($item['@type'] ?? null) ? ($item['@type'][0] ?? '') : ($item['@type'] ?? '');
                if (! in_array($type, ['Movie', 'TVSeries', 'TVSeason', 'TVEpisode', 'Episode', 'VideoObject', 'CreativeWorkSeries'], true)) {
                    continue;
                }
                $data['type'] = in_array($type, ['TVSeries', 'TVSeason', 'CreativeWorkSeries'], true) ? 'series' : 'movie';
                $data['title'] ??= $this->str($item['name'] ?? null);
                $data['description'] ??= $this->str($item['description'] ?? null);
                $image = $item['image'] ?? $item['thumbnailUrl'] ?? null;
                $image = is_array($image) ? ($image['url'] ?? $image[0] ?? null) : $image;
                $data['image'] ??= is_array($image) ? ($image['url'] ?? null) : $image;
                if ($date = $item['datePublished'] ?? $item['dateCreated'] ?? $item['uploadDate'] ?? null) {
                    $data['year'] ??= (int) substr((string) $date, 0, 4) ?: null;
                }
                if ($d = $item['duration'] ?? null) {
                    $data['duration'] ??= $this->isoMinutes((string) $d);
                }
                if ($r = $item['aggregateRating']['ratingValue'] ?? null) {
                    $data['rating'] ??= min(10, round((float) $r, 1));
                }
                $data['director'] ??= $this->names($item['director'] ?? null);
                $data['cast'] ??= $this->names($item['actor'] ?? $item['actors'] ?? null);
                $data['language'] ??= $this->str(is_array($item['inLanguage'] ?? null) ? ($item['inLanguage']['name'] ?? null) : ($item['inLanguage'] ?? null));
                $genres = $item['genre'] ?? [];
                $data['genres'] = array_merge($data['genres'], array_map('strval', (array) $genres));
            }
        }

        // 2) Open Graph / standard meta tags.
        $data['title'] ??= $meta('//meta[@property="og:title"]') ?: null;
        $data['description'] ??= $meta('//meta[@property="og:description"]') ?: ($meta('//meta[@name="description"]') ?: null);
        $data['image'] ??= $meta('//meta[@property="og:image"]') ?: ($meta('//meta[@name="twitter:image"]') ?: null);
        if ($meta('//meta[@property="og:type"]') === 'video.tv_show') {
            $data['type'] = 'series';
        }

        // 3) Fallbacks from the document itself.
        if (! $data['title']) {
            $h1 = $x->query('//h1')->item(0);
            $data['title'] = $h1 ? trim($h1->textContent) : (trim((string) $x->query('//title')->item(0)?->textContent) ?: null);
        }
        if ($data['title']) {
            // Strip " - SiteName" / " | SiteName" suffixes.
            $data['title'] = trim(preg_split('/\s+[|–—-]\s+(?=[^|–—-]+$)/u', html_entity_decode($data['title']))[0]);
        }
        if (! $data['year'] && preg_match('/\b(19[5-9]\d|20[0-4]\d)\b/', (string) $data['title'].' '.$data['description'], $m)) {
            $data['year'] = (int) $m[1];
        }
        if ($data['image']) {
            $data['image'] = SafeHttp::absolute($data['image'], $url);
        }
        if ($data['description']) {
            $data['description'] = html_entity_decode(strip_tags($data['description']), ENT_QUOTES | ENT_HTML5);
        }
        $data['genres'] = array_values(array_unique(array_filter(array_map('trim', $data['genres']))));

        return $data;
    }

    public function allowedByRobots(string $url): bool
    {
        $parts = parse_url($url);
        if (! isset($parts['host'])) {
            return false;
        }
        $robotsUrl = ($parts['scheme'] ?? 'https').'://'.$parts['host'].'/robots.txt';

        $rules = Cache::remember('robots:'.md5($robotsUrl), now()->addHours(6), function () use ($robotsUrl) {
            try {
                $txt = SafeHttp::get($robotsUrl, 500_000)['body'];
            } catch (Throwable) {
                return []; // no robots.txt = everything allowed
            }

            return $this->parseRobots($txt);
        });

        $path = rawurldecode(($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : ''));
        $verdict = true;
        $longest = -1;
        foreach ($rules as [$type, $rule]) {
            if ($rule === '') {
                continue;
            }
            $regex = '~^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($rule, '~')).'~u';
            if (preg_match($regex, $path) && strlen($rule) > $longest) {
                $longest = strlen($rule);
                $verdict = $type === 'allow';
            }
        }

        return $verdict;
    }

    /** @return list<array{0:string,1:string}> rules for "User-agent: *" */
    public function parseRobots(string $txt): array
    {
        $rules = [];
        $applies = false;
        $lastWasAgent = false;
        foreach (preg_split('/\R/', $txt) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if (! str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);
            if ($field === 'user-agent') {
                $applies = $lastWasAgent ? ($applies || $value === '*') : $value === '*';
                $lastWasAgent = true;

                continue;
            }
            $lastWasAgent = false;
            if ($applies && in_array($field, ['allow', 'disallow'], true)) {
                $rules[] = [$field, rawurldecode($value)];
            }
        }

        return $rules;
    }

    public function downloadImage(string $url): ?string
    {
        try {
            $img = SafeHttp::get($url, 5_000_000);
            $info = @getimagesizefromstring($img['body']);
            $ext = match ($info['mime'] ?? null) {
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', default => null,
            };
            if (! $ext) {
                return null;
            }
            $path = 'posters/'.now()->format('Y/m').'/'.Str::random(32).'.'.$ext;
            Storage::disk('public')->put($path, $img['body']);

            return $path;
        } catch (Throwable) {
            return null;
        }
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return new DOMXPath($doc);
    }

    private function str(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? trim(html_entity_decode($v, ENT_QUOTES | ENT_HTML5)) : null;
    }

    private function names(mixed $v): ?string
    {
        if (! $v) {
            return null;
        }
        $list = isset($v['name']) || is_string($v) ? [$v] : (array) $v;
        $names = array_filter(array_map(fn ($p) => is_array($p) ? ($p['name'] ?? null) : (is_string($p) ? $p : null), $list));

        return $names ? Str::limit(implode(', ', array_slice($names, 0, 12)), 900) : null;
    }

    private function isoMinutes(string $iso): ?int
    {
        if (is_numeric($iso)) {
            return (int) $iso;
        }
        if (preg_match('/PT(?:(\d+)H)?(?:(\d+)M)?/i', $iso, $m)) {
            return ((int) ($m[1] ?? 0)) * 60 + (int) ($m[2] ?? 0) ?: null;
        }

        return null;
    }
}
