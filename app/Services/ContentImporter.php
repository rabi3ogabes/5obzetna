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
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Imports the public facts of a movie/series page from another website (title, year,
 * type, genres, director, cast, running time) as an UNPUBLISHED draft. The source's
 * text, images and video streams are never copied: the admin (or the AI, in a catalogue
 * import) writes new text, makes new artwork and adds a video they are licensed to use.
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
            $movie = $this->createDraft($url, $this->fetchFacts($url), $categoryIds);

            return $log('imported', 'Draft created: '.$movie->title, $movie);
        } catch (Throwable $e) {
            return $log($e instanceof RobotsBlocked ? 'skipped' : 'failed', Str::limit($e->getMessage(), 500));
        }
    }

    /**
     * Download a page (respecting robots.txt) and read its public facts.
     *
     * @return array<string,mixed>
     */
    public function fetchFacts(string $url): array
    {
        if (! $this->allowedByRobots($url)) {
            throw new RobotsBlocked('Blocked by the site\'s robots.txt.');
        }

        $page = SafeHttp::get($url);
        if (! str_contains($page['content_type'], 'html')) {
            throw new RuntimeException('URL is not an HTML page.');
        }

        $data = $this->extract($page['body'], $page['url']);
        if (! $data['title']) {
            throw new RuntimeException('No title found on the page.');
        }

        return $data;
    }

    /**
     * Save the facts as an unpublished draft. The source's description and poster are left out:
     * the text and artwork are made new (by the admin, or by AI in a catalogue import).
     */
    public function createDraft(string $url, array $data, array $categoryIds = []): Movie
    {
        $movie = new Movie([
            'type' => $data['type'],
            'title' => Str::limit($data['title'], 250, ''),
            'original_title' => $data['original_title'] ? Str::limit($data['original_title'], 250, '') : null,
            'slug' => Slug::unique($data['title'], Movie::query()),
            'year' => $data['year'],
            'duration' => $data['duration'],
            'rating' => $data['rating'],
            'director' => $data['director'],
            'cast' => $data['cast'],
            'language' => $data['language'],
            'is_published' => false,
            'source_url' => mb_substr($url, 0, 1000),
        ]);
        $movie->save();

        $ids = $categoryIds;
        if ($data['genres']) {
            $ids = array_merge($ids, Category::query()->whereIn('name', $data['genres'])->pluck('id')->all());
        }
        $movie->categories()->sync(array_unique($ids));

        return $movie;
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

    /**
     * Every page URL a site lists in its sitemaps (robots.txt "Sitemap:" lines, or /sitemap.xml),
     * following sitemap indexes. Sitemaps of episodes, seasons, people, tags and blog posts are
     * skipped, as are URLs on other hosts.
     *
     * @return list<string>
     */
    public function sitemapUrls(string $siteUrl, int $limit = 20000): array
    {
        $parts = parse_url(trim($siteUrl));
        if (! isset($parts['host'])) {
            throw new RuntimeException('Type the address of the site, e.g. https://example.com');
        }
        $origin = ($parts['scheme'] ?? 'https').'://'.$parts['host'];

        $queue = [];
        try {
            $robots = SafeHttp::get($origin.'/robots.txt', 500_000)['body'];
            preg_match_all('/^\s*sitemap\s*:\s*(\S+)/im', $robots, $m);
            $queue = $m[1];
        } catch (Throwable) {
        }
        $queue = $queue ?: [$origin.'/sitemap.xml'];

        $urls = [];
        $read = 0;
        while ($queue && $read < 50 && count($urls) < $limit) {
            $sitemapUrl = array_shift($queue);
            if (! self::sameSite((string) parse_url($sitemapUrl, PHP_URL_HOST), $parts['host']) || $this->skippedSitemap($sitemapUrl)) {
                continue;
            }
            $read++;
            try {
                $xml = SafeHttp::get($sitemapUrl, 10_000_000)['body'];
            } catch (Throwable) {
                continue;
            }
            preg_match_all('~<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]\s]+)~i', $xml, $m);
            $locs = array_map(fn ($u) => html_entity_decode($u, ENT_QUOTES | ENT_XML1), $m[1]);
            if (stripos($xml, '<sitemapindex') !== false) {
                array_push($queue, ...$locs);
            } else {
                foreach ($locs as $loc) {
                    if (self::sameSite((string) parse_url($loc, PHP_URL_HOST), $parts['host'])) {
                        $urls[$loc] = true;
                    }
                }
            }
        }

        return array_slice(array_keys($urls), 0, $limit);
    }

    /**
     * The links on a page that stay on the same site, cleaned up for crawling: no fragments, no
     * tracking parameters, no files (images, scripts, PDFs…) and no account, search or feed pages.
     *
     * @return list<string>
     */
    public function pageLinks(string $html, string $pageUrl): array
    {
        $host = (string) parse_url($pageUrl, PHP_URL_HOST);
        $links = [];
        foreach ($this->xpath($html)->query('//a[@href]') as $a) {
            $href = trim($a->getAttribute('href'));
            if ($href === '' || preg_match('~^(mailto|tel|javascript|data|whatsapp|intent):~i', $href)) {
                continue;
            }
            $url = self::normalizeUrl(SafeHttp::absolute($href, $pageUrl));
            $parts = parse_url($url);
            if (! $url || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ! self::sameSite($parts['host'] ?? '', $host)) {
                continue;
            }
            $path = strtolower(rawurldecode($parts['path'] ?? '/'));
            if (preg_match('~\.(jpe?g|png|gif|webp|avif|svg|ico|css|js|json|xml|pdf|zip|rar|mp4|mkv|m3u8|mp3|woff2?|ttf)$~', $path)
                || preg_match('~/(wp-admin|wp-json|wp-login|cdn-cgi|feed|login|register|signup|account|cart|checkout|search|logout)(/|$)~', $path)
                || isset(self::queryParams($url)['replytocom'])) {
                continue;
            }
            $links[$url] = true;
        }

        return array_keys($links);
    }

    /** Drop the fragment and tracking parameters, so one page is not crawled under several addresses. */
    public static function normalizeUrl(string $url): string
    {
        $url = preg_replace('/#.*$/', '', trim($url));
        $parts = parse_url($url);
        if (! isset($parts['host'])) {
            return '';
        }
        $query = array_filter(self::queryParams($url), fn ($k) => ! preg_match('/^(utm_|fbclid|gclid|ref$|share)/i', (string) $k), ARRAY_FILTER_USE_KEY);
        ksort($query);

        // One spelling per path: sitemaps often list "/movie/فيلم" while links say "/movie/%D9%81…".
        $path = implode('/', array_map(fn ($seg) => rawurlencode(rawurldecode($seg)), explode('/', $parts['path'] ?? '/')));

        return strtolower($parts['scheme'] ?? 'https').'://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '')
            .$path.($query ? '?'.http_build_query($query) : '');
    }

    /**
     * The address a film or series is stored under: normalised, without its query string. A title
     * page is identified by its path; "?page=2" only pages through its episodes or comments.
     */
    public static function titleUrl(string $url): string
    {
        return preg_replace('/\?.*$/', '', self::normalizeUrl($url));
    }

    /** example.com and www.example.com are the same site. */
    public static function sameSite(string $a, string $b): bool
    {
        $strip = fn (string $h) => preg_replace('/^www\./', '', strtolower($h));

        return $a !== '' && $strip($a) === $strip($b);
    }

    /** @return array<string,mixed> */
    private static function queryParams(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        return $q;
    }

    /**
     * "movie" or "series" when a page is about one film or one series, else null. The page's own
     * structured data decides first (schema.org, then Open Graph); its address only when it has none.
     * Episode and season pages are not titles of their own.
     */
    public function titleKind(array $data, string $url): ?string
    {
        $types = $data['schema_types'] ?? [];
        if (in_array('Movie', $types, true)) {
            return 'movie';
        }
        if (array_intersect(['TVEpisode', 'Episode', 'TVSeason'], $types)) {
            return null;
        }
        if (array_intersect(['TVSeries', 'CreativeWorkSeries'], $types)) {
            return 'series';
        }

        return match ($data['og_type'] ?? '') {
            'video.movie' => 'movie',
            'video.tv_show' => 'series',
            'video.episode' => null,
            // The address alone is weak evidence (/movies/drama can be a listing): the page must also carry a film fact.
            default => ($data['year'] || $data['duration'] || $data['director'] || $data['cast'] || $data['genres']) ? $this->urlKind($url) : null,
        };
    }

    /** Sitemaps that never list movie or series pages. */
    private function skippedSitemap(string $url): bool
    {
        return (bool) preg_match('~(episode|season|people|person|actor|cast|tag|categor|taxonom|genre|page|post|blog|news|author|image|video)[^/]*\.xml~i', (string) parse_url($url, PHP_URL_PATH));
    }

    /** "movie" or "series" from a URL path such as /movie/x or /series/y, else null. */
    public function urlKind(string $url): ?string
    {
        $path = strtolower(rawurldecode((string) parse_url($url, PHP_URL_PATH)));
        if (preg_match('~/(episode|episodes|season|seasons|watch|download|tag|category|genre|person|people|actor)s?/~', $path)) {
            return null;
        }
        if (preg_match('~/(movie|movies|film|films|aflam)/[^/]+/?$~', $path)) {
            return 'movie';
        }
        if (preg_match('~/(series|serie|show|shows|tv|tvshows|mosalsalat|musalsalat)/[^/]+/?$~', $path)) {
            return 'series';
        }

        return null;
    }

    /** @return array<string,mixed> */
    public function extract(string $html, string $url): array
    {
        $x = $this->xpath($html);
        $meta = fn (string $q) => ($n = $x->query($q)->item(0)) instanceof \DOMElement ? trim($n->getAttribute('content')) : '';

        $data = ['type' => 'movie', 'title' => null, 'original_title' => null, 'description' => null, 'image' => null, 'year' => null,
            'duration' => null, 'rating' => null, 'director' => null, 'cast' => null, 'language' => null, 'genres' => [],
            'schema_types' => [], 'og_type' => null];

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
                $data['schema_types'][] = $type;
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
        $data['og_type'] = $meta('//meta[@property="og:type"]') ?: null;
        if ($data['og_type'] === 'video.tv_show') {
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
        if ($data['title']) {
            [$data['title'], $data['original_title']] = self::splitTitle($data['title']);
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

    /**
     * Split a title that carries both names into [Arabic title, other-language original title]:
     * "Northern Wind • شرش" or, without a separator, "7 Sbaya سبع صبايا". A number at the end of the
     * Latin name belongs to both ("Sahbek Rajel 3 صاحبك راجل" → "صاحبك راجل 3"), unless the Latin name
     * also starts with it ("13 Garibaldi Street 13 نهج غريبالدي" → "13 نهج غريبالدي"). Titles in one
     * language, or whose halves can't be told apart, are returned unchanged.
     *
     * @return array{0:string,1:?string}
     */
    public static function splitTitle(string $title): array
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title));
        $arabic = fn (string $t) => (bool) preg_match('/\p{Arabic}/u', $t);
        $latin = fn (string $t) => (bool) preg_match('/[A-Za-z]/', $t);

        if (preg_match('/^(.+?)\s+[•·|]\s+(.+)$/u', $title, $m)) {
            [$first, $second] = [trim($m[1]), trim($m[2])];
            if ($arabic($second) && ! $arabic($first)) {
                return [$second, $first];
            }
            if ($arabic($first) && ! $arabic($second)) {
                return [$first, $second];
            }

            return [$title, null];
        }

        // "Latin name Arabic name", with no separator.
        if (preg_match('/^([^\p{Arabic}]*[A-Za-z][^\p{Arabic}]*?)\s+[-–—:]?\s*(\p{Arabic}.*)$/u', $title, $m) && ! $latin($m[2])) {
            [$other, $ar] = [trim($m[1], " \t-–—:"), trim($m[2])];
            if (preg_match('/^(.*\S)\s+(\d+)$/u', $other, $n)) {
                if (preg_match('/^'.$n[2].'\b/', $n[1])) {
                    [$other, $ar] = [$n[1], $n[2].' '.$ar];
                } elseif (! preg_match('/\d/', $ar)) {
                    $ar .= ' '.$n[2];
                }
            }

            return [$ar, $other];
        }

        return [$title, null];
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
