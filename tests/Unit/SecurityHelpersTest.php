<?php

namespace Tests\Unit;

use App\Support\HtmlSanitizer;
use App\Support\SafeHttp;
use App\Support\Slug;
use App\Support\VideoSource;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SecurityHelpersTest extends TestCase
{
    public function test_sanitizer_keeps_formatting_and_drops_scripts(): void
    {
        $html = HtmlSanitizer::clean(
            '<h2 onclick="x()">عنوان</h2><p style="color:red">نص <a href="javascript:alert(1)">bad</a> <a href="https://example.com">ok</a></p>'
            .'<script>alert(1)</script><iframe src="https://evil"></iframe><img src="data:image/svg+xml;base64,AAA" onerror="x"><img src="/storage/a.jpg" alt="a">'
        );

        $this->assertStringContainsString('<h2>عنوان</h2>', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
        $this->assertStringContainsString('src="/storage/a.jpg"', $html);
        foreach (['<script', 'onclick', 'onerror', 'style=', 'javascript:', '<iframe', 'data:image'] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }
    }

    public function test_external_links_get_safe_rel(): void
    {
        $html = HtmlSanitizer::clean('<a href="https://example.com" target="_blank">x</a>');

        $this->assertMatchesRegularExpression('/rel="[^"]*noopener/', $html);
    }

    public static function blockedUrls(): array
    {
        return [
            ['ftp://example.com/file'],
            ['file:///etc/passwd'],
            ['http://127.0.0.1/'],
            ['http://localhost/'],
            ['http://10.1.2.3/'],
            ['http://192.168.0.10/'],
            ['http://169.254.169.254/latest/meta-data/'],
            ['http://[::1]/'],
            ['http://user:pass@93.184.216.34/'],
            ['http://93.184.216.34:22/'],
        ];
    }

    #[DataProvider('blockedUrls')]
    public function test_safe_http_blocks_internal_targets(string $url): void
    {
        $this->expectException(RuntimeException::class);
        SafeHttp::assertPublicUrl($url);
    }

    public function test_safe_http_accepts_public_ip_and_resolves_relative_links(): void
    {
        $this->assertSame('93.184.216.34', SafeHttp::assertPublicUrl('https://93.184.216.34/page'));
        $this->assertSame('https://site.example/a/b', SafeHttp::absolute('/a/b', 'https://site.example/x/y'));
        $this->assertSame('https://cdn.example/i.jpg', SafeHttp::absolute('//cdn.example/i.jpg', 'https://site.example/'));
    }

    public function test_video_sources(): void
    {
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0', VideoSource::from('https://youtu.be/dQw4w9WgXcQ')->url);
        $this->assertSame('https://player.vimeo.com/video/123456', VideoSource::from('https://vimeo.com/123456')->url);
        $this->assertSame('file', VideoSource::from('https://cdn.example.com/v/movie.mp4')->kind);
        $this->assertNull(VideoSource::from('https://unknown-host.example/embed/1'));
        $this->assertNull(VideoSource::from('javascript:alert(1)'));
        $this->assertTrue(VideoSource::hostAllowed(''));
    }

    public function test_arabic_slugs(): void
    {
        $this->assertSame('ليالي-المدينة', Slug::make('  ليالي   المدينة! '));
        $this->assertSame('the-silent-harbor-2024', Slug::make('The Silent Harbor (2024)'));
        $this->assertSame('item', Slug::make('<>'), 'Falls back to a safe default');
    }
}
