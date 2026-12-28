<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Episode;
use App\Models\Movie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function movie(array $attrs = []): Movie
    {
        $movie = Movie::create($attrs + [
            'type' => 'series',
            'title' => 'ليالي المدينة',
            'slug' => 'ليالي-المدينة',
            'description' => 'وصف تجريبي للمسلسل.',
            'is_published' => true,
            'published_at' => now()->subDay(),
        ]);
        $movie->categories()->attach(Category::first());

        return $movie;
    }

    public function test_home_page_renders_with_security_headers(): void
    {
        $this->movie();

        $res = $this->get('/');

        $res->assertOk()
            ->assertSee('ليالي المدينة')
            ->assertSee('application/ld+json', false)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString("default-src 'self'", $res->headers->get('Content-Security-Policy'));
    }

    public function test_category_movie_and_episode_pages(): void
    {
        $movie = $this->movie();
        Episode::create(['movie_id' => $movie->id, 'season' => 1, 'number' => 2, 'slug' => 'episode-2', 'is_published' => true]);
        $category = Category::first();

        $this->get($category->url())->assertOk()->assertSee($movie->title);
        $this->get($movie->url())->assertOk()->assertSee('"@type":"TVSeries"', false);
        $this->get($movie->url().'/episode-2')->assertOk()->assertSee('TVEpisode');
    }

    public function test_movie_page_shows_the_trailer(): void
    {
        $movie = $this->movie(['type' => 'movie', 'trailer_url' => 'https://www.youtube.com/watch?v=kd16fCaemY8']);

        $this->get($movie->url())->assertOk()
            ->assertSee('id="trailer"', false)
            ->assertSee('https://www.youtube-nocookie.com/embed/kd16fCaemY8', false)
            ->assertSee('href="#trailer"', false);

        $movie->update(['trailer_url' => 'https://evil.example.com/clip']);
        $this->get($movie->url())->assertOk()->assertDontSee('id="trailer"', false);
    }

    public function test_unpublished_and_unknown_content_returns_404(): void
    {
        $draft = $this->movie(['title' => 'Draft', 'slug' => 'draft', 'is_published' => false]);

        $this->get($draft->url())->assertNotFound();
        $this->get('/watch/does-not-exist')->assertNotFound();
        $this->get('/category/does-not-exist')->assertNotFound();
    }

    public function test_policy_pages_exist(): void
    {
        foreach (['privacy-policy', 'terms-of-use', 'dmca', 'cookies-policy', 'disclaimer', 'about-us'] as $slug) {
            $this->get('/page/'.$slug)->assertOk();
        }
    }

    public function test_search_is_noindex_and_suggest_returns_json(): void
    {
        $this->movie();

        $this->get('/search?q='.urlencode('ليالي'))->assertOk()->assertSee('noindex', false)->assertSee('ليالي المدينة');
        $this->getJson('/search/suggest?q='.urlencode('ليالي'))->assertOk()->assertJsonPath('0.title', 'ليالي المدينة');
    }

    public function test_sitemaps_robots_and_feed(): void
    {
        $movie = $this->movie();

        $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->get('/sitemap-movies-1.xml')->assertOk()->assertSee(rawurlencode('ليالي-المدينة'), false);
        $this->get('/sitemap-pages.xml')->assertOk();
        $this->get('/sitemap-categories.xml')->assertOk();
        $this->get('/feed')->assertOk()->assertSee($movie->title);

        // Outside production everything is blocked so staging never gets indexed.
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
    }

    public function test_visits_are_tracked_but_bots_are_not(): void
    {
        $this->get('/', ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120'])->assertOk();
        $this->assertDatabaseCount('visits', 1);

        $this->get('/', ['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)'])->assertOk();
        $this->assertDatabaseCount('visits', 1);
    }
}
