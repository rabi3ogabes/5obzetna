<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;

/**
 * Analyzes the final rendered HTML of a page — exactly what Google receives —
 * and returns a weighted checklist plus a 0–100 score.
 */
class SeoAnalyzer
{
    public const PASS = 'pass';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    private array $checks = [];

    /**
     * @param  array{focus_keyword?:?string, min_words?:int, indexable?:bool, status?:int}  $options
     * @return array{score:int, checks:list<array>}
     */
    public function analyze(string $html, string $url, array $options = []): array
    {
        $this->checks = [];
        $keyword = trim((string) ($options['focus_keyword'] ?? ''));
        $minWords = $options['min_words'] ?? 300;
        $indexable = $options['indexable'] ?? true;
        $status = $options['status'] ?? 200;

        $doc = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $x = new DOMXPath($doc);

        $this->add('status', 'HTTP status', $status === 200 ? self::PASS : self::FAIL, 10,
            $status === 200 ? 'Page answers 200 OK.' : "Page answers HTTP {$status}; search engines will not index it.");

        // Title
        $title = trim($this->text($x, '//title'));
        $tl = mb_strlen($title);
        $this->add('title', 'Title tag', match (true) {
            $tl === 0 => self::FAIL,
            $tl >= 30 && $tl <= 65 => self::PASS,
            default => self::WARN,
        }, 10, $tl === 0 ? 'Missing <title>.' : "Title is {$tl} characters (ideal 30–65): “{$title}”");

        // Meta description
        $desc = trim($this->attr($x, '//meta[@name="description"]', 'content'));
        $dl = mb_strlen($desc);
        $this->add('meta_description', 'Meta description', match (true) {
            $dl === 0 => self::FAIL,
            $dl >= 70 && $dl <= 160 => self::PASS,
            default => self::WARN,
        }, 10, $dl === 0 ? 'Missing meta description — Google will pick random text.' : "Description is {$dl} characters (ideal 70–160).");

        // H1
        $h1s = $x->query('//h1');
        $h1Count = $h1s->length;
        $h1 = $h1Count ? trim($h1s->item(0)->textContent) : '';
        $this->add('h1', 'Single H1 heading', $h1Count === 1 ? self::PASS : ($h1Count === 0 ? self::FAIL : self::WARN), 8,
            $h1Count === 1 ? "H1: “{$h1}”" : "Found {$h1Count} H1 headings (should be exactly 1).");

        // Subheadings
        $h2 = $x->query('//h2')->length;
        $this->add('headings', 'Subheadings (H2)', $h2 > 0 ? self::PASS : self::WARN, 3,
            $h2 > 0 ? "{$h2} H2 headings structure the content." : 'Add H2 subheadings to structure the content.');

        // Canonical
        $canonical = $this->attr($x, '//link[@rel="canonical"]', 'href');
        $this->add('canonical', 'Canonical URL', $canonical && str_starts_with($canonical, 'http') ? self::PASS : self::FAIL, 6,
            $canonical ? "Canonical: {$canonical}" : 'Missing <link rel="canonical"> (risk of duplicate content).');

        // Robots
        $robots = strtolower($this->attr($x, '//meta[@name="robots"]', 'content'));
        $noindex = str_contains($robots, 'noindex');
        if ($indexable) {
            $this->add('robots', 'Indexable', $noindex ? self::FAIL : self::PASS, 8,
                $noindex ? 'Page is set to noindex — Google will not show it.' : 'Page can be indexed.');
        }

        // Lang + viewport + charset
        $lang = $this->attr($x, '//html', 'lang');
        $this->add('lang', 'Language attribute', $lang ? self::PASS : self::WARN, 3, $lang ? "lang=\"{$lang}\"" : 'Add lang attribute to <html>.');
        $viewport = $this->attr($x, '//meta[@name="viewport"]', 'content');
        $this->add('viewport', 'Mobile viewport', $viewport ? self::PASS : self::FAIL, 4, $viewport ? 'Mobile friendly viewport set.' : 'Missing viewport meta tag (bad on mobile).');

        // Open Graph / Twitter
        $og = array_filter([
            'og:title' => $this->attr($x, '//meta[@property="og:title"]', 'content'),
            'og:description' => $this->attr($x, '//meta[@property="og:description"]', 'content'),
            'og:image' => $this->attr($x, '//meta[@property="og:image"]', 'content'),
            'og:url' => $this->attr($x, '//meta[@property="og:url"]', 'content'),
        ]);
        $missingOg = array_diff(['og:title', 'og:description', 'og:image', 'og:url'], array_keys($og));
        $this->add('open_graph', 'Open Graph (social sharing)', count($missingOg) === 0 ? self::PASS : (count($og) ? self::WARN : self::FAIL), 5,
            count($missingOg) === 0 ? 'All Open Graph tags present.' : 'Missing: '.implode(', ', $missingOg).'.');
        $twitter = $this->attr($x, '//meta[@name="twitter:card"]', 'content');
        $this->add('twitter', 'Twitter card', $twitter ? self::PASS : self::WARN, 2, $twitter ? "twitter:card = {$twitter}" : 'Missing twitter:card.');

        // Structured data
        $types = [];
        $invalid = 0;
        foreach ($x->query('//script[@type="application/ld+json"]') as $node) {
            $data = json_decode($node->textContent, true);
            if (! is_array($data)) {
                $invalid++;

                continue;
            }
            foreach (isset($data['@graph']) ? $data['@graph'] : [$data] as $item) {
                if (isset($item['@type'])) {
                    $types[] = is_array($item['@type']) ? implode('/', $item['@type']) : $item['@type'];
                }
            }
        }
        $this->add('schema', 'Structured data (JSON-LD)', $invalid ? self::FAIL : (count($types) ? self::PASS : self::WARN), 8,
            $invalid ? "{$invalid} JSON-LD block(s) are invalid JSON." : (count($types) ? 'Types: '.implode(', ', array_unique($types)) : 'No schema.org data — rich results are not possible.'));

        // Images alt
        $imgs = $x->query('//body//img');
        $noAlt = 0;
        foreach ($imgs as $img) {
            if (trim($img->getAttribute('alt')) === '') {
                $noAlt++;
            }
        }
        $this->add('img_alt', 'Image alt texts', $noAlt === 0 ? self::PASS : ($noAlt <= 2 ? self::WARN : self::FAIL), 5,
            $imgs->length === 0 ? 'No images on the page.' : ($noAlt === 0 ? "All {$imgs->length} images have alt text." : "{$noAlt} of {$imgs->length} images have no alt text."));

        // Content length (main area only)
        $main = $x->query('//main')->item(0) ?? $x->query('//body')->item(0);
        $mainText = '';
        if ($main) {
            $clone = $main->cloneNode(true);
            foreach ((new DOMXPath($doc))->query('.//script|.//style|.//nav|.//footer', $clone) as $n) {
                $n->parentNode?->removeChild($n);
            }
            $mainText = trim(preg_replace('/\s+/u', ' ', $clone->textContent));
        }
        $words = $this->wordCount($mainText);
        $this->add('content_length', 'Content length', $words >= $minWords ? self::PASS : ($words >= $minWords / 2 ? self::WARN : self::FAIL), 8,
            "{$words} words of content (recommended ≥ {$minWords}).");

        // Links
        $host = parse_url($url, PHP_URL_HOST);
        $internal = 0;
        $external = 0;
        foreach ($x->query('//main//a[@href]') as $a) {
            $href = $a->getAttribute('href');
            $h = parse_url($href, PHP_URL_HOST);
            if (! $h || $h === $host) {
                $internal++;
            } else {
                $external++;
            }
        }
        $this->add('internal_links', 'Internal links', $internal >= 3 ? self::PASS : ($internal > 0 ? self::WARN : self::FAIL), 4,
            "{$internal} internal and {$external} external links in the content.");

        // URL
        $path = (string) parse_url($url, PHP_URL_PATH);
        $decoded = rawurldecode($path) ?: "/";
        $urlOk = mb_strlen($decoded) <= 90 && ! preg_match('/[A-Z_]|\.php|\?/', $decoded);
        $this->add('url', 'Clean URL', $urlOk ? self::PASS : self::WARN, 3,
            $urlOk ? "URL is short and readable: {$decoded}" : 'URL should be short, lowercase and use hyphens.');

        // HTML size
        $kb = (int) round(strlen($html) / 1024);
        $this->add('html_size', 'HTML size', $kb <= 150 ? self::PASS : ($kb <= 400 ? self::WARN : self::FAIL), 2, "HTML document is {$kb} KB.");

        // Focus keyword
        if ($keyword === '') {
            $this->add('keyword', 'Focus keyword', self::WARN, 5, 'Set a focus keyword to check keyword placement.');
        } else {
            $kw = mb_strtolower($keyword);
            $in = fn (string $haystack) => mb_strpos(mb_strtolower($haystack), $kw) !== false;
            $slugKw = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '-', $keyword));
            $density = $words > 0 ? round(substr_count(mb_strtolower($mainText), $kw) * max(1, $this->wordCount($keyword)) / $words * 100, 2) : 0;

            $this->add('kw_title', 'Keyword in title', $in($title) ? self::PASS : self::FAIL, 5, $in($title) ? "“{$keyword}” appears in the title." : "Add “{$keyword}” to the title.");
            $this->add('kw_description', 'Keyword in description', $in($desc) ? self::PASS : self::WARN, 4, $in($desc) ? 'Keyword appears in the meta description.' : 'Add the keyword to the meta description.');
            $this->add('kw_h1', 'Keyword in H1', $in($h1) ? self::PASS : self::WARN, 3, $in($h1) ? 'Keyword appears in the H1.' : 'Add the keyword to the H1.');
            $this->add('kw_url', 'Keyword in URL', str_contains(mb_strtolower($decoded), $slugKw) ? self::PASS : self::WARN, 3, str_contains(mb_strtolower($decoded), $slugKw) ? 'Keyword appears in the URL.' : 'Use the keyword in the URL slug.');
            $this->add('kw_density', 'Keyword density', $density >= 0.5 && $density <= 3 ? self::PASS : self::WARN, 3, "Keyword density is {$density}% (ideal 0.5–3%).");
        }

        return ['score' => $this->score(), 'checks' => $this->checks];
    }

    private function add(string $key, string $label, string $status, int $weight, string $message): void
    {
        $this->checks[] = compact('key', 'label', 'status', 'weight', 'message');
    }

    private function score(): int
    {
        $total = 0;
        $got = 0;
        foreach ($this->checks as $c) {
            $total += $c['weight'];
            $got += $c['weight'] * match ($c['status']) {
                self::PASS => 1,
                self::WARN => 0.5,
                default => 0,
            };
        }

        return $total ? (int) round($got / $total * 100) : 0;
    }

    private function text(DOMXPath $x, string $q): string
    {
        $n = $x->query($q)->item(0);

        return $n ? $n->textContent : '';
    }

    private function attr(DOMXPath $x, string $q, string $attr): string
    {
        $n = $x->query($q)->item(0);

        return $n instanceof \DOMElement ? trim($n->getAttribute($attr)) : '';
    }

    /** Unicode-aware word count (str_word_count() ignores Arabic). */
    public function wordCount(string $text): int
    {
        return preg_match_all('/[\p{L}\p{N}]+/u', $text);
    }
}
