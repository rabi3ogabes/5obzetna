<?php

namespace Tests\Feature\Admin;

use App\Models\AiGeneration;
use App\Models\Movie;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ai\ClaudeWriter;
use App\Services\Ai\HiggsfieldImage;
use App\Support\AiSettings;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AiTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const CLAUDE_KEY = 'sk-ant-test-1234567890abcdWXYZ';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => null, 'services.gemini.key' => null, 'services.higgsfield.key' => null, 'services.higgsfield.secret' => null]);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function saveSettings(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->admin)->put('/admin/ai', array_merge([
            'ai_text_enabled' => '1', 'ai_image_enabled' => '1',
            'ai_claude_model' => 'claude-opus-5-6', 'ai_claude_effort' => 'medium',
            'ai_writing_instructions' => 'Friendly tone.',
            'ai_image_provider' => 'nano_banana', 'ai_nano_banana_model' => 'gemini-3-pro-image-preview',
            'ai_higgsfield_model' => 'bytedance/seedream/v4/text-to-image', 'ai_higgsfield_arguments' => '{"resolution": "2K"}',
            'ai_image_style' => 'Cinematic. No text.',
        ], $overrides));
    }

    /** Make the Claude SDK talk to a fake HTTP client and record what it sends. */
    private function fakeClaude(array $responses, array &$history): void
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));
        $this->app->bind(ClaudeWriter::class, fn () => new ClaudeWriter(new GuzzleClient(['handler' => $stack])));
    }

    private function claudeMessage(array $fields, string $stopReason = 'end_turn'): PsrResponse
    {
        return new PsrResponse(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6',
            'content' => [
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
                ['type' => 'text', 'text' => json_encode($fields, JSON_UNESCAPED_UNICODE)],
            ],
            'stop_reason' => $stopReason, 'stop_sequence' => null, 'stop_details' => null,
            'usage' => ['input_tokens' => 321, 'output_tokens' => 654],
        ]));
    }

    private function png(int $w = 200, int $h = 300): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 20, 60));
        ob_start();
        imagepng($img);

        return ob_get_clean();
    }

    public function test_api_keys_are_stored_encrypted_and_never_shown_again(): void
    {
        $this->saveSettings(['claude_key' => self::CLAUDE_KEY, 'gemini_key' => 'AIzaSyTestKey9876'])
            ->assertRedirect(route('admin.ai.edit'));

        $stored = Setting::query()->whereKey('secret_claude_key')->value('value');
        $this->assertNotSame(self::CLAUDE_KEY, $stored);
        $this->assertSame(self::CLAUDE_KEY, Crypt::decryptString($stored));
        $this->assertArrayNotHasKey('secret_claude_key', Setting::allCached(), 'Secrets stay out of the shared settings');

        $page = $this->actingAs($this->admin)->get('/admin/ai')->assertOk();
        $page->assertDontSee(self::CLAUDE_KEY)->assertDontSee($stored)->assertSee('WXYZ');

        // An empty field keeps the key; the remove box deletes it.
        $this->saveSettings();
        $this->assertSame(self::CLAUDE_KEY, AiSettings::secret('claude_key'));
        $this->saveSettings(['remove_claude_key' => '1']);
        $this->assertNull(AiSettings::secret('claude_key'));
        $this->assertSame('AIzaSyTestKey9876', AiSettings::secret('gemini_key'));
    }

    public function test_settings_are_validated(): void
    {
        $this->saveSettings(['ai_claude_model' => 'gpt-5', 'ai_higgsfield_model' => '../../etc', 'ai_higgsfield_arguments' => 'not json', 'claude_key' => 'has spaces in it'])
            ->assertSessionHasErrors(['ai_claude_model', 'ai_higgsfield_model', 'ai_higgsfield_arguments', 'claude_key']);
    }

    public function test_claude_writes_sanitized_movie_text_through_the_sdk(): void
    {
        $this->saveSettings(['claude_key' => self::CLAUDE_KEY]);
        $history = [];
        $this->fakeClaude([$this->claudeMessage([
            'excerpt' => 'ملخص قصير',
            'description' => '<h2>القصة</h2><p>نص <strong>جميل</strong></p><script>alert(1)</script>',
            'meta_title' => 'مشاهدة فيلم الاختبار',
            'meta_description' => str_repeat('وصف ', 60),
            'focus_keyword' => 'فيلم الاختبار',
            'poster_prompt' => 'A lone lighthouse at dusk',
        ])], $history);

        $res = $this->actingAs($this->admin)->postJson('/admin/ai/text', [
            'target' => 'movie',
            'context' => ['title' => 'فيلم الاختبار', 'year' => '2026', 'notes' => 'كوميديا عائلية', 'secret_field' => 'ignored'],
        ])->assertOk();

        $fields = $res->json('fields');
        $this->assertStringContainsString('<strong>جميل</strong>', $fields['description']);
        $this->assertStringNotContainsString('<script', $fields['description']);
        $this->assertLessThanOrEqual(170, mb_strlen($fields['meta_description']));
        $this->assertSame('A lone lighthouse at dusk', $fields['poster_prompt']);

        // What the SDK sent to the Claude API.
        $request = $history[0]['request'];
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('/v1/messages', $request->getUri()->getPath());
        $this->assertStringContainsString(self::CLAUDE_KEY, $request->getHeaderLine('x-api-key').$request->getHeaderLine('Authorization'));
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $this->assertSame('claude-opus-5-6', $body['model']);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertSame('medium', $body['output_config']['effort']);
        $this->assertStringContainsString('كوميديا عائلية', $body['messages'][0]['content']);
        $this->assertStringNotContainsString('ignored', $body['messages'][0]['content']);
        $this->assertStringContainsString('Friendly tone.', $body['system']);

        $log = AiGeneration::sole();
        $this->assertTrue($log->success);
        $this->assertSame(654, $log->output_tokens);
    }

    public function test_claude_errors_become_clear_messages_and_are_logged(): void
    {
        $this->saveSettings(['claude_key' => self::CLAUDE_KEY]);
        $history = [];
        $this->fakeClaude([new PsrResponse(401, ['Content-Type' => 'application/json'], json_encode([
            'type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key'],
        ]))], $history);

        $this->actingAs($this->admin)->postJson('/admin/ai/text', ['target' => 'page', 'context' => ['title' => 'سياسة الخصوصية']])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Claude rejected the API key. Check it in AI settings.']);

        $this->assertFalse(AiGeneration::sole()->success);
    }

    public function test_claude_refusal_is_reported(): void
    {
        $this->saveSettings(['claude_key' => self::CLAUDE_KEY]);
        $history = [];
        $this->fakeClaude([$this->claudeMessage([], 'refusal')], $history);

        $this->actingAs($this->admin)->postJson('/admin/ai/text', ['target' => 'category', 'context' => ['name' => 'دراما']])
            ->assertStatus(422)->assertJsonPath('message', 'Claude declined to write this. Rephrase your notes and try again.');
    }

    public function test_text_generation_needs_a_key_a_title_and_an_admin(): void
    {
        $this->postJson('/admin/ai/text', ['target' => 'movie'])->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create(['is_admin' => false]))->postJson('/admin/ai/text', ['target' => 'movie'])->assertForbidden();

        $this->actingAs($this->admin)->postJson('/admin/ai/text', ['target' => 'movie', 'context' => ['title' => 'X']])
            ->assertStatus(422)->assertJsonPath('message', 'Add your Claude API key in AI settings first.');
        $this->actingAs($this->admin)->postJson('/admin/ai/text', ['target' => 'movie', 'context' => []])
            ->assertStatus(422)->assertJsonPath('message', 'Type a title first (and optional notes), then ask Claude to write.');
    }

    public function test_nano_banana_poster_is_drafted_then_attached_on_save(): void
    {
        Storage::fake('public');
        $this->saveSettings(['gemini_key' => 'AIzaSyTestKey9876']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => 'Here is your poster'],
            ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode($this->png())]],
        ]]]]])]);

        $path = $this->actingAs($this->admin)->postJson('/admin/ai/image', ['kind' => 'poster', 'title' => 'فيلم الذكاء'])
            ->assertOk()->json('path');

        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', 'AIzaSyTestKey9876')
            && str_ends_with($r->url(), 'models/gemini-3-pro-image-preview:generateContent')
            && $r['generationConfig']['imageConfig']['aspectRatio'] === '2:3'
            && str_contains($r['contents'][0]['parts'][0]['text'], 'فيلم الذكاء'));
        $this->assertStringStartsWith('ai-drafts/', $path);
        Storage::disk('public')->assertExists($path);

        $this->actingAs($this->admin)->post('/admin/movies', [
            'type' => 'movie', 'title' => 'فيلم الذكاء', 'ai_poster' => $path,
        ])->assertRedirect();

        $movie = Movie::where('title', 'فيلم الذكاء')->sole();
        $this->assertStringStartsWith('posters/', $movie->poster);
        Storage::disk('public')->assertExists($movie->poster);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_forged_draft_paths_and_non_images_are_rejected(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('backdrops/someone-else.png', $this->png());

        $this->actingAs($this->admin)->post('/admin/movies', [
            'type' => 'movie', 'title' => 'Forged', 'ai_poster' => 'backdrops/someone-else.png',
        ])->assertRedirect();
        $this->assertNull(Movie::where('title', 'Forged')->sole()->poster);

        $this->saveSettings(['gemini_key' => 'AIzaSyTestKey9876']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode('<svg onload="alert(1)"></svg>')]],
        ]]]]])]);
        $this->actingAs($this->admin)->postJson('/admin/ai/image', ['kind' => 'backdrop', 'prompt' => 'A city at night'])
            ->assertStatus(422)->assertJsonPath('message', 'The provider returned a file that is not a valid PNG, JPEG or WebP image.');
    }

    public function test_higgsfield_queues_polls_and_downloads(): void
    {
        Storage::fake('public');
        $this->saveSettings(['ai_image_provider' => 'higgsfield', 'higgsfield_key' => 'hf-key', 'higgsfield_secret' => 'hf-secret']);
        $png = $this->png(320, 180);
        $this->app->bind(HiggsfieldImage::class, fn () => new class($png) extends HiggsfieldImage
        {
            public float $pollDelay = 0;

            public function __construct(private string $png) {}

            protected function download(string $url): string
            {
                return $url === 'https://cdn.higgsfield.ai/out.png' ? $this->png : '';
            }
        });
        Http::fake([
            'api.higgsfield.ai/bytedance/*' => Http::response(['request_id' => 'abc', 'status_url' => 'https://api.higgsfield.ai/requests/abc/status', 'cancel_url' => 'https://api.higgsfield.ai/requests/abc/cancel']),
            'api.higgsfield.ai/requests/abc/status' => Http::sequence()
                ->push(['status' => 'queued'])
                ->push(['status' => 'in_progress'])
                ->push(['status' => 'completed', 'images' => [['url' => 'https://cdn.higgsfield.ai/out.png']]]),
        ]);

        $this->actingAs($this->admin)->postJson('/admin/ai/image', ['kind' => 'backdrop', 'prompt' => 'Desert road at sunset'])
            ->assertOk()->assertJsonStructure(['path', 'url']);

        Http::assertSent(fn ($r) => $r->url() === 'https://api.higgsfield.ai/bytedance/seedream/v4/text-to-image'
            && $r->hasHeader('Authorization', 'Key hf-key:hf-secret')
            && $r['aspect_ratio'] === '16:9' && $r['resolution'] === '2K');
        $this->assertSame('higgsfield', AiGeneration::sole()->provider);
    }

    public function test_higgsfield_key_is_never_sent_to_another_host(): void
    {
        $this->saveSettings(['higgsfield_key' => 'hf-key', 'higgsfield_secret' => 'hf-secret']);
        Http::fake(['api.higgsfield.ai/*' => Http::response(['request_id' => 'x', 'status_url' => 'https://evil.example.com/steal'])]);

        $this->actingAs($this->admin)->postJson('/admin/ai/image', ['kind' => 'poster', 'provider' => 'higgsfield', 'prompt' => 'x'])
            ->assertStatus(422)->assertJsonPath('message', 'Higgsfield returned an unexpected status address.');
        Http::assertSentCount(1);
    }

    public function test_connection_test_for_nano_banana(): void
    {
        $this->saveSettings(['gemini_key' => 'AIzaSyTestKey9876']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 400)]);

        $this->actingAs($this->admin)->from('/admin/ai')->post('/admin/ai/test/nano_banana')
            ->assertRedirect('/admin/ai')->assertSessionHas('error');
    }

    public function test_ai_panel_appears_on_the_content_forms(): void
    {
        foreach (['/admin/movies/create', '/admin/pages/create', '/admin/categories/create', '/admin/ai'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk()->assertSee($url === '/admin/ai' ? 'Claude API key' : 'AI assistant');
        }
    }
}
