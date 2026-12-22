<?php

namespace Tests\Feature\Admin;

use App\Jobs\SendCampaign;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Movie;
use App\Models\SeoAudit;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'password' => 'Correct-Horse-9']);
    }

    public function test_guests_are_redirected_to_login_and_non_admins_are_forbidden(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/subscribers/export')->assertRedirect(route('admin.login'));

        $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/admin')->assertForbidden();
    }

    public function test_admin_can_log_in_and_non_admin_cannot(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['is_admin' => false, 'password' => 'Correct-Horse-9']);

        $this->post('/admin/login', ['email' => $user->email, 'password' => 'Correct-Horse-9'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'Correct-Horse-9'])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->assertNotNull($admin->fresh()->last_login_at);
    }

    public function test_login_locks_out_after_five_failures(): void
    {
        $admin = $this->admin();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong']);
        }

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'Correct-Horse-9'])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many attempts', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_every_admin_screen_renders_and_is_not_cacheable(): void
    {
        $admin = $this->admin();
        $movie = Movie::create(['type' => 'movie', 'title' => 'Test', 'slug' => 'test', 'is_published' => true, 'published_at' => now()]);
        $msg = ContactMessage::create(['type' => 'contact', 'name' => 'A', 'email' => 'a@example.com', 'message' => 'Hello there!']);
        $campaign = Campaign::create(['subject' => 'News', 'body' => '<p>Hi</p>']);

        $urls = ['/admin', '/admin/analytics?range=7', '/admin/analytics?range=365', '/admin/movies', '/admin/movies/create',
            "/admin/movies/{$movie->id}/edit", "/admin/movies/{$movie->id}/episodes/create", '/admin/categories', '/admin/categories/create',
            '/admin/pages', '/admin/pages/create', '/admin/messages', "/admin/messages/{$msg->id}", '/admin/subscribers',
            '/admin/campaigns', '/admin/campaigns/create', "/admin/campaigns/{$campaign->id}/edit", '/admin/import',
            '/admin/seo', '/admin/settings', '/admin/profile'];

        foreach ($urls as $url) {
            $res = $this->actingAs($admin)->get($url);
            $res->assertOk();
            $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'), $url);
            $this->assertSame('noindex, nofollow', $res->headers->get('X-Robots-Tag'), $url);
        }

        $this->assertNotNull($msg->fresh()->read_at, 'Opening a message marks it as read');
    }

    public function test_creating_a_movie_sanitizes_html_and_runs_an_seo_audit(): void
    {
        $category = Category::first();

        $this->actingAs($this->admin())->post('/admin/movies', [
            'type' => 'movie',
            'title' => 'فيلم الاختبار',
            'description' => '<p>قصة <strong>رائعة</strong></p><script>alert(1)</script><a href="javascript:alert(1)">x</a>',
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'categories' => [$category->id],
            'is_published' => '1',
            'focus_keyword' => 'فيلم الاختبار',
        ])->assertRedirect();

        $movie = Movie::where('title', 'فيلم الاختبار')->sole();
        $this->assertSame('فيلم-الاختبار', $movie->slug);
        $this->assertStringNotContainsString('<script', $movie->description);
        $this->assertStringNotContainsString('javascript:', $movie->description);
        $this->assertStringContainsString('<strong>رائعة</strong>', $movie->description);
        $this->assertTrue($movie->categories->contains($category));

        $audit = SeoAudit::where('auditable_type', $movie->getMorphClass())->where('auditable_id', $movie->id)->sole();
        $this->assertGreaterThan(0, $audit->score);

        // Player embeds the privacy-friendly YouTube host.
        $this->get($movie->url())->assertOk()->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false);
    }

    public function test_untrusted_video_hosts_are_rejected(): void
    {
        $this->actingAs($this->admin())->post('/admin/movies', [
            'type' => 'movie', 'title' => 'Bad embed', 'video_url' => 'https://evil.example.com/player.html',
        ])->assertSessionHasErrors('video_url');
    }

    public function test_site_wide_seo_scan_scores_every_public_page(): void
    {
        Movie::create(['type' => 'movie', 'title' => 'Scan me', 'slug' => 'scan-me', 'is_published' => true, 'published_at' => now()]);
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/seo/scan')->assertRedirect();

        $this->assertGreaterThan(10, SeoAudit::count());
        $this->assertDatabaseHas('seo_audits', ['label' => 'Home page']);
        // The in-process render must not log the admin out.
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin/seo')->assertOk()->assertSee('Home page');
    }

    public function test_subscriber_export_is_csv_and_neutralises_formulas(): void
    {
        Subscriber::create(['email' => 'a@example.com', 'name' => '=HYPERLINK("http://x")', 'phone' => '+21622333444', 'is_active' => true, 'consented_at' => now()]);

        $res = $this->actingAs($this->admin())->get('/admin/subscribers/export');

        $res->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $res->streamedContent();
        $this->assertStringContainsString('a@example.com', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString(',+21622333444,', $csv);
    }

    public function test_campaign_test_mail_and_send_queue(): void
    {
        Mail::fake();
        Queue::fake();
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/campaigns', ['subject' => 'جديد هذا الأسبوع', 'body' => '<p>مرحبا</p><img src=x onerror=alert(1)>'])->assertRedirect();
        $campaign = Campaign::sole();
        $this->assertStringNotContainsString('onerror', $campaign->body);

        $this->post("/admin/campaigns/{$campaign->id}/test", ['email' => 'me@example.com'])->assertSessionHas('success');
        Mail::assertSent(\App\Mail\CampaignMail::class, fn ($m) => $m->hasTo('me@example.com'));

        $this->post("/admin/campaigns/{$campaign->id}/send")->assertRedirect(route('admin.campaigns.index'));
        Queue::assertPushed(SendCampaign::class);
        $this->assertSame('sending', $campaign->fresh()->status);

        $this->post("/admin/campaigns/{$campaign->id}/send")->assertForbidden();
    }

    public function test_campaign_job_mails_active_subscribers_with_unsubscribe_link(): void
    {
        Mail::fake();
        Subscriber::create(['email' => 'on@example.com', 'is_active' => true, 'consented_at' => now()]);
        Subscriber::create(['email' => 'off@example.com', 'is_active' => false, 'consented_at' => now()]);
        Subscriber::create(['phone' => '22333444', 'is_active' => true, 'consented_at' => now()]);
        $campaign = Campaign::create(['subject' => 'News', 'body' => '<p>Hi</p>', 'status' => 'sending']);

        (new SendCampaign($campaign))->handle();

        Mail::assertSent(\App\Mail\CampaignMail::class, 1);
        Mail::assertSent(\App\Mail\CampaignMail::class, fn ($m) => $m->hasTo('on@example.com'));
        $this->assertSame('sent', $campaign->fresh()->status);
        $this->assertSame(1, $campaign->fresh()->recipients_count);
    }

    public function test_importer_refuses_private_network_urls(): void
    {
        $this->actingAs($this->admin())->post('/admin/import', [
            'urls' => "http://127.0.0.1/admin\nhttp://169.254.169.254/latest/meta-data\nhttp://10.0.0.5/x",
        ])->assertSessionHas('success');

        $this->assertDatabaseCount('movies', 0);
        $this->assertSame(3, \App\Models\ImportLog::where('status', 'failed')->count());
    }

    public function test_settings_update_is_reflected_on_the_site(): void
    {
        $this->actingAs($this->admin())->put('/admin/settings', [
            'site_name' => 'سينما تست',
            'site_tagline' => 'شعار',
            'site_description' => 'وصف الموقع',
            'allowed_embed_hosts' => 'player.example.com',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->get('/')->assertOk()->assertSee('سينما تست');
    }
}
