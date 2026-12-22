<?php

namespace Tests\Feature\Admin;

use App\Jobs\ImportCatalogItem;
use App\Models\AiGeneration;
use App\Models\Category;
use App\Models\ImportLog;
use App\Models\Movie;
use App\Models\User;
use App\Services\Ai\ClaudeWriter;
use App\Support\AiSettings;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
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
        config(['services.anthropic.key' => null, 'services.gemini.key' => null, 'services.higgsfield.key' => null, 'services.higgsfield.secret' => null]);
        $this->admin = User::factory()->create(['is_admin' => true]);
        Storage::fake('public');
    }

    private function url(string $path): string
    {
        return '/'.config('site.admin_path').$path;
    }

    private function fakeSourceSite(): void
    {
        $s = self::SITE;
        $urlset = fn (array $paths) => '<?xml version="1.0"?><urlset>'.implode('', array_map(fn ($p) => "<url><loc>{$s}{$p}</loc></url>", $paths)).'</urlset>';
        $moviePage = '<html><head><title>Northern Wind • شرش - Source</title>'
            .'<meta property="og:image" content="'.$s.'/images/source-poster.jpg">'
            .'<script type="application/ld+json">'.json_encode([
                '@type' => 'Movie', 'name' => 'Northern Wind • شرش', 'description' => 'SOURCE TEXT that must not be copied',
                'image' => $s.'/images/source-poster.jpg', 'datePublished' => '2017-03-01', 'duration' => 'PT91M',
                'director' => ['@type' => 'Person', 'name' => 'وليد مطار'], 'actor' => [['name' => 'محمد أمين حمزاوي']], 'genre' => ['دراما'],
            ], JSON_UNESCAPED_UNICODE).'</script></head><body><h1>Northern Wind</h1></body></html>';

        Http::fake([
            "{$s}/robots.txt" => Http::response("User-agent: *\nDisallow: /watch\nDisallow: /movie/blocked\nSitemap: {$s}/sitemap.xml", 200, ['Content-Type' => 'text/plain']),
            "{$s}/sitemap.xml" => Http::response('<?xml version="1.0"?><sitemapindex>'
                ."<sitemap><loc>{$s}/sitemaps/movies-1.xml</loc></sitemap><sitemap><loc>{$s}/sitemaps/series-1.xml</loc></sitemap>"
                ."<sitemap><loc>{$s}/sitemaps/episodes-1.xml</loc></sitemap><sitemap><loc>{$s}/sitemaps/people.xml</loc></sitemap></sitemapindex>", 200, ['Content-Type' => 'application/xml']),
            "{$s}/sitemaps/movies-1.xml" => Http::response($urlset(['/movie/northern-wind', '/movie/blocked', '/watch/123']), 200, ['Content-Type' => 'application/xml']),
            "{$s}/sitemaps/series-1.xml" => Http::response($urlset(['/series/7-sbaya']), 200, ['Content-Type' => 'application/xml']),
            "{$s}/sitemaps/*" => Http::response($urlset(['/episode/1', '/people/someone']), 200, ['Content-Type' => 'application/xml']),
            "{$s}/movie/northern-wind" => Http::response($moviePage, 200, ['Content-Type' => 'text/html; charset=utf-8']),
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

    public function test_sitemap_lists_film_and_series_pages_that_robots_txt_allows(): void
    {
        $this->fakeSourceSite();

        $this->actingAs($this->admin)->post($this->url('/import/sitemap'), ['site_url' => self::SITE])
            ->assertRedirect()->assertSessionHas('success');

        $catalog = session('catalog');
        $this->assertSame([self::SITE.'/movie/northern-wind'], array_column($catalog['movie'], 'url'), 'Disallowed and /watch pages are left out');
        $this->assertSame([self::SITE.'/series/7-sbaya'], array_column($catalog['series'], 'url'));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'episodes-1.xml') || str_contains($r->url(), 'people.xml'));
    }

    public function test_queued_title_becomes_a_draft_with_ai_text_and_a_new_poster_and_nothing_copied(): void
    {
        $this->fakeSourceSite();
        $this->enableAi();
        $drama = Category::query()->create(['name' => 'دراما', 'slug' => 'drama']);

        // The queue is "sync" in tests: the job runs as soon as it is dispatched.
        $this->actingAs($this->admin)->post($this->url('/import/queue'), [
            'catalog' => [self::SITE.'/movie/northern-wind'], 'ai_text' => '1', 'ai_image' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $movie = Movie::query()->sole();
        $this->assertSame('شرش', $movie->title);
        $this->assertSame('Northern Wind', $movie->original_title);
        $this->assertSame(2017, $movie->year);
        $this->assertSame(91, $movie->duration);
        $this->assertSame('وليد مطار', $movie->director);
        $this->assertFalse($movie->is_published);
        $this->assertStringContainsString('نص أصلي كتبه الذكاء الاصطناعي', $movie->description);
        $this->assertStringNotContainsString('SOURCE TEXT', (string) $movie->description.$movie->excerpt);
        $this->assertSame('فيلم شرش', $movie->focus_keyword);
        $this->assertStringStartsWith('posters/', $movie->poster);
        Storage::disk('public')->assertExists($movie->poster);
        $this->assertTrue($movie->categories->contains($drama));

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'source-poster.jpg'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'generativelanguage.googleapis.com')
            && str_contains(json_encode($r->data()), 'lonely harbour'));

        $log = ImportLog::query()->sole();
        $this->assertSame('imported', $log->status);
        $this->assertSame($movie->id, $log->movie_id);
        $this->assertSame(2, AiGeneration::query()->where('success', true)->count());
    }

    public function test_title_is_imported_even_when_ai_fails_and_the_reason_is_noted(): void
    {
        // Registered first, so it wins over the working image response in fakeSourceSite().
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'quota exceeded']], 429)]);
        $this->fakeSourceSite();
        AiSettings::putSecret('gemini_key', 'AIzaSyTestKey9876');

        $this->actingAs($this->admin)->post($this->url('/import/queue'), [
            'catalog' => [self::SITE.'/movie/northern-wind'], 'ai_image' => '1',
        ])->assertRedirect();

        $this->assertNull(Movie::query()->sole()->poster);
        $log = ImportLog::query()->sole();
        $this->assertSame('imported', $log->status);
        $this->assertStringContainsString('poster not made', $log->message);
    }

    public function test_ai_options_need_their_keys(): void
    {
        $this->actingAs($this->admin)->post($this->url('/import/queue'), [
            'catalog' => [self::SITE.'/movie/northern-wind'], 'ai_text' => '1',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(0, ImportLog::query()->count());
    }

    public function test_waiting_titles_can_be_cancelled_and_imported_ones_are_not_queued_again(): void
    {
        Queue::fake();
        Movie::query()->create(['title' => 'Old', 'slug' => 'old', 'source_url' => self::SITE.'/series/7-sbaya']);

        $this->actingAs($this->admin)->post($this->url('/import/queue'), [
            'catalog' => [self::SITE.'/movie/northern-wind', self::SITE.'/series/7-sbaya'],
        ])->assertRedirect();

        Queue::assertPushed(ImportCatalogItem::class, 1);
        $log = ImportLog::query()->sole();
        $this->assertSame('queued', $log->status);

        $this->actingAs($this->admin)->post($this->url('/import/cancel'))->assertRedirect();
        $this->assertSame('cancelled', $log->fresh()->status);

        // A cancelled title is left alone when its job comes up.
        $this->app->call([new ImportCatalogItem($log->id, [], false, false), 'handle']);
        $this->assertSame(1, Movie::query()->count());
    }

    public function test_single_page_import_takes_only_the_facts(): void
    {
        $this->fakeSourceSite();

        $this->actingAs($this->admin)->post($this->url('/import'), ['urls' => self::SITE.'/movie/northern-wind'])->assertRedirect();

        $movie = Movie::query()->sole();
        $this->assertSame('شرش', $movie->title);
        $this->assertNull($movie->description);
        $this->assertNull($movie->poster);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'source-poster.jpg'));
    }
}
