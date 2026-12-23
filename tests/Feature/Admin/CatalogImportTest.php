<?php

namespace Tests\Feature\Admin;

use App\Jobs\CrawlSite;
use App\Jobs\ImportCatalogItem;
use App\Models\AiGeneration;
use App\Models\Category;
use App\Models\CrawlRun;
use App\Models\ImportLog;
use App\Models\Movie;
use App\Models\User;
use App\Services\Ai\ClaudeWriter;
use App\Services\ContentImporter;
use App\Services\SiteCrawler;
use App\Support\AiSettings;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogImportTest extends TestCase
{
    use RefreshDatabase;

    /** A public IP as host, so SafeHttp needs no DNS lookup in tests. */
    private const SITE = 'https://93.184.216.34';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => null, 'services.gemini.key' => null, 'services.higgsfield.key' => null,
            'services.higgsfield.secret' => null, 'site.crawl_delay_ms' => 0]);
        $this->admin = User::factory()->create(['is_admin' => true]);
        Storage::fake('public');
    }

    private function url(string $path): string
    {
        return '/'.config('site.admin_path').$path;
    }

    private static function html(string $title, array $links = [], array $jsonLd = [], string $ogType = ''): string
    {
        $s = self::SITE;

        return '<html><head><title>'.$title.' - Source</title>'
            .'<meta property="og:image" content="'.$s.'/images/source-poster.jpg">'
            .($ogType ? '<meta property="og:type" content="'.$ogType.'">' : '')
            .($jsonLd ? '<script type="application/ld+json">'.json_encode($jsonLd, JSON_UNESCAPED_UNICODE).'</script>' : '')
            .'</head><body><h1>'.$title.'</h1>'
            .implode('', array_map(fn ($href) => '<a href="'.$href.'">link</a>', $links)).'</body></html>';
    }

    /**
     * A small streaming site: a home page, a listing, film and series pages, an episode,
     * a page robots.txt forbids, files and a link to another site.
     */
    private function fakeSourceSite(): void
    {
        $s = self::SITE;
        $page = fn (string $html) => Http::response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
        $xml = fn (string $body) => Http::response($body, 200, ['Content-Type' => 'application/xml']);
        $movieLd = fn (string $name) => ['@type' => 'Movie', 'name' => $name, 'description' => 'SOURCE TEXT that must not be copied',
            'image' => $s.'/images/source-poster.jpg', 'datePublished' => '2017-03-01', 'duration' => 'PT91M',
            'director' => ['@type' => 'Person', 'name' => 'وليد مطار'], 'actor' => [['name' => 'محمد أمين حمزاوي']], 'genre' => ['دراما']];

        Http::fake([
            "{$s}/robots.txt" => Http::response("User-agent: *\nDisallow: /watch\nDisallow: /movie/blocked\nSitemap: {$s}/sitemap.xml", 200, ['Content-Type' => 'text/plain']),
            "{$s}/sitemap.xml" => $xml("<?xml version=\"1.0\"?><sitemapindex><sitemap><loc>{$s}/sitemaps/movies-1.xml</loc></sitemap>"
                ."<sitemap><loc>{$s}/sitemaps/episodes-1.xml</loc></sitemap></sitemapindex>"),
            "{$s}/sitemaps/movies-1.xml" => $xml("<?xml version=\"1.0\"?><urlset><url><loc>{$s}/movie/northern-wind</loc></url><url><loc>{$s}/movie/blocked</loc></url></urlset>"),
            "{$s}/sitemaps/episodes-1.xml" => $xml("<?xml version=\"1.0\"?><urlset><url><loc>{$s}/episode/1</loc></url></urlset>"),
            "{$s}/movie/northern-wind" => $page(self::html('Northern Wind • شرش', ['/'], $movieLd('Northern Wind • شرش'))),
            "{$s}/movies" => $page(self::html('Films', ['/movie/from-listing', '/movies/drama', 'https://other.example/movie/x'])),
            "{$s}/movies/drama" => $page(self::html('Drama films')),
            "{$s}/series/7-sbaya" => $page(self::html('7 Sbaya سبع صبايا', ['/episode/1'], [], 'video.tv_show')),
            "{$s}/episode/1" => $page(self::html('Episode 1', [], ['@type' => 'TVEpisode', 'name' => 'Episode 1'])),
            "{$s}/movie/from-listing" => $page(self::html('From the listing', ['/movie/too-deep'], $movieLd('From the listing'))),
            "{$s}/movie/too-deep" => $page(self::html('Too deep', [], $movieLd('Too deep'))),
            "{$s}/" => $page(self::html('Home', ['/movies', '/series/7-sbaya', '/watch/123', '/images/a.jpg',
                '/movie/northern-wind#comments', '/movies?utm_source=menu', 'mailto:x@example.com', 'https://other.example/'])),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
                ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode($this->png())]],
            ]]]]]),
            '*' => Http::response('not found', 404),
        ]);
    }

    private function enableAi(): void
    {
        AiSettings::putSecret('claude_key', 'sk-ant-test-1234567890abcdWXYZ');
        AiSettings::putSecret('gemini_key', 'AIzaSyTestKey9876');
        $stack = HandlerStack::create(new MockHandler([new PsrResponse(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6',
            'content' => [['type' => 'text', 'text' => json_encode([
                'excerpt' => 'فيلم تونسي عن الرحيل والحلم.',
                'description' => '<h2>عن الفيلم</h2><p>نص أصلي كتبه الذكاء الاصطناعي.</p>',
                'meta_title' => 'مشاهدة فيلم شرش',
                'meta_description' => 'فيلم شرش التونسي من إخراج وليد مطار، قصة عن الحلم والهجرة.',
                'focus_keyword' => 'فيلم شرش',
                'poster_prompt' => 'A lonely harbour at dusk, warm and cold tones.',
            ], JSON_UNESCAPED_UNICODE)]],
            'stop_reason' => 'end_turn', 'stop_sequence' => null, 'stop_details' => null,
            'usage' => ['input_tokens' => 100, 'output_tokens' => 200],
        ]))]));
        $this->app->bind(ClaudeWriter::class, fn () => new ClaudeWriter(new GuzzleClient(['handler' => $stack])));
    }

    private function png(): string
    {
        $img = imagecreatetruecolor(200, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 20, 60, 200));
        ob_start();
        imagepng($img);

        return ob_get_clean();
    }

    private function crawl(array $overrides = [])
    {
        // The queue is "sync" in tests: the whole crawl runs inside this request.
        return $this->actingAs($this->admin)->post($this->url('/import/crawl'), array_merge([
            'site_url' => self::SITE.'/', 'max_depth' => 2, 'max_pages' => 100,
        ], $overrides));
    }

    private function fetched(string $path): int
    {
        return Http::recorded(fn (HttpRequest $r) => $r->url() === self::SITE.$path)->count();
    }

    public function test_crawl_follows_links_and_imports_only_film_and_series_pages(): void
    {
        $this->fakeSourceSite();
        $films = Category::query()->create(['name' => 'أفلام عربية', 'slug' => 'arabic-films']);
        $tvSeries = Category::query()->create(['name' => 'مسلسلات تونسية', 'slug' => 'tunisian-series']);

        $this->crawl(['movie_category' => $films->id, 'series_category' => $tvSeries->id])->assertRedirect()->assertSessionHas('success');

        $run = CrawlRun::query()->sole();
        $this->assertSame('finished', $run->status);
        $this->assertEqualsCanonicalizing(
            [self::SITE.'/movie/northern-wind', self::SITE.'/series/7-sbaya', self::SITE.'/movie/from-listing'],
            Movie::query()->pluck('source_url')->all(),
            'The sitemap film, the series and the film two clicks away are imported; the listing, category and episode pages are not'
        );
        $this->assertSame(3, $run->titles_found);

        $series = Movie::query()->where('source_url', self::SITE.'/series/7-sbaya')->sole();
        $this->assertSame('series', $series->type);
        $this->assertSame('سبع صبايا', $series->title);
        $this->assertSame('7 Sbaya', $series->original_title);
        $this->assertEquals([$tvSeries->id], $series->categories->pluck('id')->all());
        $film = Movie::query()->where('source_url', self::SITE.'/movie/from-listing')->sole();
        $this->assertEquals([$films->id], $film->categories->pluck('id')->all());
        $this->assertTrue(Movie::query()->where('is_published', true)->doesntExist());

        // Depth 2 stops before /movie/too-deep; robots.txt, files, other sites and mail links are never requested.
        $this->assertSame(0, $this->fetched('/movie/too-deep'));
        $this->assertSame(0, $this->fetched('/watch/123'));
        $this->assertSame(0, $this->fetched('/movie/blocked'));
        $this->assertSame(0, $this->fetched('/images/a.jpg'));
        $this->assertSame(0, $this->fetched('/images/source-poster.jpg'));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'other.example'));
        // Fragments and tracking parameters do not make a page count twice.
        $this->assertSame(1, $this->fetched('/movie/northern-wind'));
        $this->assertSame(1, $this->fetched('/movies'));
    }

    public function test_deeper_crawl_reaches_sub_sub_links(): void
    {
        $this->fakeSourceSite();

        $this->crawl(['max_depth' => 3])->assertRedirect();

        $this->assertTrue(Movie::query()->where('source_url', self::SITE.'/movie/too-deep')->exists());
    }

    public function test_crawl_stops_at_the_page_limit(): void
    {
        $this->fakeSourceSite();
        $crawler = app(SiteCrawler::class);
        $run = $crawler->start(self::SITE.'/', 3, 2, [], $this->admin->id);

        $this->assertFalse($crawler->step($run));

        $run->refresh();
        $this->assertSame('finished', $run->status);
        $this->assertSame(2, $run->pages_visited);
        $this->assertStringContainsString('limit', $run->message);
    }

    public function test_crawl_can_be_stopped_and_only_one_runs_at_a_time(): void
    {
        Queue::fake();
        $this->crawl()->assertRedirect()->assertSessionHas('success');
        $run = CrawlRun::query()->sole();

        $this->crawl()->assertSessionHasErrors('site_url');
        $this->actingAs($this->admin)->getJson($this->url("/import/crawl/{$run->id}"))
            ->assertOk()->assertJson(['status' => 'running', 'visited' => 0, 'waiting' => 1, 'titles' => 0]);

        $this->actingAs($this->admin)->post($this->url("/import/crawl/{$run->id}/stop"))->assertRedirect();
        $this->assertSame('stopped', $run->fresh()->status);
        $this->assertFalse(app(SiteCrawler::class)->step($run->fresh()));
        $this->actingAs($this->admin)->get($this->url('/import'))->assertOk()->assertSee('Crawl of 93.184.216.34');
    }

    public function test_crawled_title_gets_ai_text_and_a_new_poster_without_fetching_the_page_twice(): void
    {
        $this->fakeSourceSite();
        $this->enableAi();
        $drama = Category::query()->create(['name' => 'دراما', 'slug' => 'drama']);

        $this->crawl(['site_url' => self::SITE.'/movie/northern-wind', 'max_depth' => 1, 'ai_text' => '1', 'ai_image' => '1'])->assertRedirect();

        $movie = Movie::query()->where('source_url', self::SITE.'/movie/northern-wind')->sole();
        $this->assertSame('شرش', $movie->title);
        $this->assertSame('Northern Wind', $movie->original_title);
        $this->assertSame(2017, $movie->year);
        $this->assertSame(91, $movie->duration);
        $this->assertSame('وليد مطار', $movie->director);
        $this->assertFalse($movie->is_published);
        $this->assertStringContainsString('نص أصلي كتبه الذكاء الاصطناعي', $movie->description);
        $this->assertStringNotContainsString('SOURCE TEXT', (string) $movie->description.$movie->excerpt);
        $this->assertStringStartsWith('posters/', $movie->poster);
        Storage::disk('public')->assertExists($movie->poster);
        $this->assertTrue($movie->categories->contains($drama));
        $this->assertSame(1, $this->fetched('/movie/northern-wind'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'generativelanguage.googleapis.com')
            && str_contains(json_encode($r->data()), 'lonely harbour'));
        $this->assertSame(2, AiGeneration::query()->where('success', true)->count());
    }

    public function test_title_is_imported_even_when_ai_fails_and_the_reason_is_noted(): void
    {
        // Registered first, so it wins over the working image response in fakeSourceSite().
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'quota exceeded']], 429)]);
        $this->fakeSourceSite();
        AiSettings::putSecret('gemini_key', 'AIzaSyTestKey9876');
        $log = ImportLog::create(['url' => self::SITE.'/movie/northern-wind', 'status' => 'queued', 'user_id' => $this->admin->id]);

        ImportCatalogItem::dispatch($log->id, [], false, true);

        $this->assertNull(Movie::query()->sole()->poster);
        $this->assertSame('imported', $log->fresh()->status);
        $this->assertStringContainsString('poster not made', $log->fresh()->message);
    }

    public function test_existing_drafts_get_ai_text_and_posters_without_touching_what_they_have(): void
    {
        $this->fakeSourceSite();
        $this->enableAi();
        $bare = Movie::query()->create(['type' => 'movie', 'title' => 'شرش', 'original_title' => 'Northern Wind', 'year' => 2017, 'slug' => 'a']);
        $written = Movie::query()->create(['type' => 'movie', 'title' => 'كتبته', 'slug' => 'b', 'description' => '<p>My own text.</p>', 'poster' => 'posters/mine.jpg']);
        $published = Movie::query()->create(['type' => 'movie', 'title' => 'منشور', 'slug' => 'c', 'is_published' => true]);

        $this->actingAs($this->admin)->get(route('admin.import.index'))->assertOk()->assertSee('Write the drafts with AI');
        $this->actingAs($this->admin)->post(route('admin.import.ai-fill'), ['ai_text' => '1', 'ai_image' => '1', 'limit' => 25])
            ->assertRedirect()->assertSessionHas('success');

        $bare->refresh();
        $this->assertStringContainsString('نص أصلي كتبه الذكاء الاصطناعي', $bare->description);
        $this->assertStringStartsWith('posters/', $bare->poster);
        Storage::disk('public')->assertExists($bare->poster);
        $this->assertFalse($bare->is_published);
        $this->assertSame('<p>My own text.</p>', $written->fresh()->description);
        $this->assertSame('posters/mine.jpg', $written->fresh()->poster);
        $this->assertNull($published->fresh()->description);
        $this->assertSame(2, AiGeneration::query()->where('success', true)->count(), 'One text and one poster, for the bare draft only');
    }

    public function test_writing_drafts_with_ai_needs_the_keys(): void
    {
        Queue::fake();
        Movie::query()->create(['type' => 'movie', 'title' => 'شرش', 'slug' => 'a']);

        $this->actingAs($this->admin)->post(route('admin.import.ai-fill'), ['ai_text' => '1', 'limit' => 5])->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('admin.import.ai-fill'), ['limit' => 5])->assertSessionHas('error');
        Queue::assertNothingPushed();
    }

    public function test_ai_options_need_their_keys(): void
    {
        Queue::fake();
        $this->crawl(['ai_text' => '1'])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(0, CrawlRun::query()->count());
    }

    public function test_waiting_imports_can_be_cancelled(): void
    {
        $log = ImportLog::create(['url' => self::SITE.'/movie/northern-wind', 'status' => 'queued', 'user_id' => $this->admin->id]);

        $this->actingAs($this->admin)->post($this->url('/import/cancel'))->assertRedirect();
        $this->assertSame('cancelled', $log->fresh()->status);

        // A cancelled title is left alone when its job comes up.
        $this->app->call([new ImportCatalogItem($log->id, [], false, false), 'handle']);
        $this->assertSame(0, Movie::query()->count());
    }

    public function test_bilingual_titles_are_split_into_title_and_original_title(): void
    {
        $cases = [
            'Northern Wind • شرش' => ['شرش', 'Northern Wind'],
            'شرش | Northern Wind' => ['شرش', 'Northern Wind'],
            '7 Sbaya سبع صبايا' => ['سبع صبايا', '7 Sbaya'],
            'Sahbek Rajel 3 صاحبك راجل' => ['صاحبك راجل 3', 'Sahbek Rajel 3'],
            '13 Garibaldi Street 13 نهج غريبالدي' => ['13 نهج غريبالدي', '13 Garibaldi Street'],
            "For Catherine's eyes من أجل عيون كاترين" => ['من أجل عيون كاترين', "For Catherine's eyes"],
            'Nefta Football Club -نادي نفطة لكرة القدم' => ['نادي نفطة لكرة القدم', 'Nefta Football Club'],
            'شرش' => ['شرش', null],
            'Spider-Man 2' => ['Spider-Man 2', null],
        ];
        foreach ($cases as $title => $expected) {
            $this->assertSame($expected, ContentImporter::splitTitle($title), $title);
        }
    }

    public function test_jobs_carry_on_when_the_worker_was_stopped_mid_way(): void
    {
        Queue::fake();
        $run = CrawlRun::create(['start_url' => self::SITE.'/', 'host' => '93.184.216.34', 'status' => 'running', 'max_pages' => 100, 'max_depth' => 3]);
        $log = ImportLog::create(['url' => self::SITE.'/movie/x', 'status' => 'processing', 'user_id' => $this->admin->id]);

        (new CrawlSite($run->id))->failed(new MaxAttemptsExceededException('worker stopped'));
        (new ImportCatalogItem($log->id, [3], false, false, ['title' => 'X']))->failed(new MaxAttemptsExceededException('worker stopped'));

        $this->assertSame('running', $run->fresh()->status);
        Queue::assertPushed(CrawlSite::class, fn ($job) => $job->runId === $run->id);
        $this->assertSame('queued', $log->fresh()->status);
        Queue::assertPushed(ImportCatalogItem::class, fn ($job) => $job->logId === $log->id && $job->categoryIds === [3] && $job->facts === ['title' => 'X']);

        // A real error still stops the crawl.
        (new CrawlSite($run->id))->failed(new \RuntimeException('boom'));
        $this->assertSame('failed', $run->fresh()->status);
    }

    public function test_tidy_command_splits_titles_and_files_drafts_by_type(): void
    {
        $films = Category::query()->firstOrCreate(['name' => 'أفلام عربية'], ['slug' => 'arabic-films']);
        $tvSeries = Category::query()->firstOrCreate(['name' => 'مسلسلات تونسية'], ['slug' => 'tunisian-series']);
        $series = Movie::query()->create(['type' => 'series', 'title' => '7 Sbaya سبع صبايا', 'slug' => 'a', 'source_url' => self::SITE.'/series/a']);
        $film = Movie::query()->create(['type' => 'movie', 'title' => 'Sahbek Rajel 3 صاحبك راجل', 'slug' => 'b', 'source_url' => self::SITE.'/movie/b']);
        $published = Movie::query()->create(['type' => 'movie', 'title' => 'Done Right صحيح', 'slug' => 'c', 'source_url' => self::SITE.'/movie/c', 'is_published' => true]);
        $own = Movie::query()->create(['type' => 'movie', 'title' => 'Mine فيلمي', 'slug' => 'd']);

        $this->artisan('site:tidy-imports', ['--series-category' => 'مسلسلات تونسية', '--movie-category' => (string) $films->id, '--dry-run' => true])->assertSuccessful();
        $this->assertSame('7 Sbaya سبع صبايا', $series->fresh()->title);

        $this->artisan('site:tidy-imports', ['--series-category' => 'مسلسلات تونسية', '--movie-category' => (string) $films->id])
            ->expectsOutputToContain('split 2 title(s) and filed 2 draft(s)')->assertSuccessful();

        $this->assertSame(['سبع صبايا', '7 Sbaya'], [$series->fresh()->title, $series->fresh()->original_title]);
        $this->assertSame('صاحبك راجل 3', $film->fresh()->title);
        $this->assertEquals([$tvSeries->id], $series->categories()->pluck('categories.id')->all());
        $this->assertEquals([$films->id], $film->categories()->pluck('categories.id')->all());
        $this->assertSame('Done Right صحيح', $published->fresh()->title, 'Published titles are left alone');
        $this->assertSame('Mine فيلمي', $own->fresh()->title, 'Titles not from an import are left alone');
        $this->artisan('site:tidy-imports', ['--movie-category' => 'Nope'])->assertFailed();
    }

    public function test_one_page_under_two_spellings_of_its_address_is_imported_once(): void
    {
        $s = self::SITE;
        $encoded = '/movie/fawfaa-%D9%81%D9%88%D9%81%D8%B9%D8%A9';
        $this->assertSame($s.$encoded, ContentImporter::normalizeUrl($s.'/movie/fawfaa-فوفعة'));
        $this->assertSame($s.$encoded, ContentImporter::normalizeUrl($s.$encoded.'#top'));

        // The sitemap lists the Arabic address as text; the home page links to it percent-encoded.
        Http::fake([
            "{$s}/robots.txt" => Http::response("User-agent: *\nSitemap: {$s}/sitemap.xml", 200, ['Content-Type' => 'text/plain']),
            "{$s}/sitemap.xml" => Http::response("<?xml version=\"1.0\"?><urlset><url><loc>{$s}/movie/fawfaa-فوفعة</loc></url></urlset>", 200, ['Content-Type' => 'application/xml']),
            "{$s}{$encoded}" => Http::response(self::html('fawfaa فوفعة', [], ['@type' => 'Movie', 'name' => 'fawfaa فوفعة']), 200, ['Content-Type' => 'text/html']),
            "{$s}/" => Http::response(self::html('Home', [$encoded, '/movie/fawfaa-فوفعة']), 200, ['Content-Type' => 'text/html']),
            '*' => Http::response('not found', 404),
        ]);

        $this->crawl()->assertRedirect();

        $this->assertSame(1, Movie::query()->count());
        $this->assertSame($s.$encoded, Movie::query()->sole()->source_url);
        $this->assertSame(1, CrawlRun::query()->sole()->titles_found);
    }

    public function test_paged_copies_and_second_listings_of_a_title_are_not_imported_again(): void
    {
        $s = self::SITE;
        $ld = ['@type' => 'Movie', 'name' => 'Khochkhach خشخاش', 'datePublished' => '2005-01-01'];
        Http::fake([
            "{$s}/robots.txt" => Http::response('User-agent: *', 200, ['Content-Type' => 'text/plain']),
            "{$s}/movie/khochkhach?page=2" => Http::response(self::html('Khochkhach خشخاش', [], $ld), 200, ['Content-Type' => 'text/html']),
            "{$s}/movie/khochkhach" => Http::response(self::html('Khochkhach خشخاش', ['/movie/khochkhach?page=2', '/movie/fleur-doubli'], $ld), 200, ['Content-Type' => 'text/html']),
            "{$s}/movie/fleur-doubli" => Http::response(self::html("Fleur d'oubli خشخاش", [], ['@type' => 'Movie', 'name' => "Fleur d'oubli خشخاش", 'datePublished' => '2005-06-01']), 200, ['Content-Type' => 'text/html']),
            '*' => Http::response('not found', 404),
        ]);

        $this->crawl(['site_url' => $s.'/movie/khochkhach'])->assertRedirect();

        $this->assertSame([$s.'/movie/khochkhach'], Movie::query()->pluck('source_url')->all());
        $this->assertSame(1, $this->fetched('/movie/fleur-doubli'), 'The second listing is still visited for its links');
    }

    public function test_tidy_command_removes_drafts_imported_twice(): void
    {
        $raw = self::SITE.'/movie/jad-جاد';
        $encoded = ContentImporter::normalizeUrl($raw);
        $first = Movie::query()->create(['type' => 'movie', 'title' => 'جاد', 'slug' => 'jad', 'source_url' => $encoded]);
        $copy = Movie::query()->create(['type' => 'movie', 'title' => 'جاد', 'slug' => 'jad-2', 'source_url' => $raw]);
        $other = Movie::query()->create(['type' => 'movie', 'title' => 'غيبوبة', 'slug' => 'g', 'source_url' => self::SITE.'/movie/غيبوبة']);
        $copy->forceFill(['updated_at' => now()->subHour()])->saveQuietly();

        $this->artisan('site:tidy-imports')->assertSuccessful();
        $this->assertSame(3, Movie::query()->count(), 'Without --dedupe nothing is deleted');

        $this->artisan('site:tidy-imports', ['--dedupe' => true])->expectsOutputToContain('Removed 1 duplicate draft(s)')->assertSuccessful();

        $this->assertModelExists($first);
        $this->assertModelMissing($copy);

        // A "?page=" copy of a series page, and one film listed under two foreign names.
        $series = Movie::query()->create(['type' => 'series', 'title' => 'الدوامة', 'slug' => 's1', 'source_url' => self::SITE.'/series/el-dawama']);
        $page2 = Movie::query()->create(['type' => 'series', 'title' => 'الدوامة', 'slug' => 's2', 'source_url' => self::SITE.'/series/el-dawama?page=2']);
        $english = Movie::query()->create(['type' => 'movie', 'title' => 'خشخاش', 'year' => 2005, 'slug' => 'k1', 'source_url' => self::SITE.'/movie/khochkhach']);
        $french = Movie::query()->create(['type' => 'movie', 'title' => 'خشخاش', 'year' => 2005, 'slug' => 'k2', 'source_url' => self::SITE.'/movie/fleur-doubli']);
        $remake = Movie::query()->create(['type' => 'movie', 'title' => 'خشخاش', 'year' => 2024, 'slug' => 'k3', 'source_url' => self::SITE.'/movie/khochkhach-2024']);

        $this->artisan('site:tidy-imports', ['--dedupe' => true, '--dry-run' => true])->expectsOutputToContain('Would remove 2 duplicate draft(s)')->assertSuccessful();
        $this->artisan('site:tidy-imports', ['--dedupe' => true])->expectsOutputToContain('Removed 2 duplicate draft(s)')->assertSuccessful();

        $this->assertModelExists($series);
        $this->assertModelMissing($page2);
        $this->assertModelExists($english);
        $this->assertModelMissing($french);
        $this->assertModelExists($remake, 'Another year is another film');
        $this->assertSame(ContentImporter::normalizeUrl(self::SITE.'/movie/غيبوبة'), $other->fresh()->source_url, 'Addresses are stored in one spelling');
    }

    public function test_single_page_import_takes_only_the_facts(): void
    {
        $this->fakeSourceSite();

        $this->actingAs($this->admin)->post($this->url('/import'), ['urls' => self::SITE.'/movie/northern-wind'])->assertRedirect();

        $movie = Movie::query()->sole();
        $this->assertSame('شرش', $movie->title);
        $this->assertNull($movie->description);
        $this->assertNull($movie->poster);
        $this->assertSame(0, $this->fetched('/images/source-poster.jpg'));
    }
}
