<?php

namespace Tests\Unit;

use App\Services\SeoAnalyzer;
use Tests\TestCase;

class SeoAnalyzerTest extends TestCase
{
    private function checkStatus(array $result, string $key): string
    {
        return collect($result['checks'])->firstWhere('key', $key)['status'];
    }

    public function test_well_optimised_page_scores_high(): void
    {
        $body = str_repeat('<p>مسلسل ليالي المدينة قصة درامية مشوقة عن عائلة تونسية تعيش أحداثًا غير متوقعة في المدينة القديمة. </p>', 25);
        $links = implode('', array_map(fn ($i) => "<a href=\"/watch/x{$i}\">رابط {$i}</a>", range(1, 5)));
        $html = <<<HTML
<!DOCTYPE html><html lang="ar"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>مشاهدة مسلسل ليالي المدينة كامل بجودة عالية</title>
<meta name="description" content="شاهد مسلسل ليالي المدينة كامل بجودة عالية: قصة درامية مشوقة عن عائلة تونسية وأسرار المدينة القديمة.">
<link rel="canonical" href="https://site.example/watch/ليالي-المدينة">
<meta property="og:title" content="ليالي المدينة"><meta property="og:description" content="قصة"><meta property="og:image" content="https://site.example/p.jpg"><meta property="og:url" content="https://site.example/watch/x">
<meta name="twitter:card" content="summary_large_image">
<script type="application/ld+json">{"@context":"https://schema.org","@type":"TVSeries","name":"ليالي المدينة"}</script>
</head><body><h1>مسلسل ليالي المدينة</h1><h2>القصة</h2>{$body}<img src="/p.jpg" alt="ليالي المدينة">{$links}</body></html>
HTML;

        $result = (new SeoAnalyzer)->analyze($html, 'https://site.example/watch/'.rawurlencode('ليالي-المدينة'), ['focus_keyword' => 'ليالي المدينة', 'min_words' => 150]);

        $this->assertGreaterThanOrEqual(90, $result['score']);
        $this->assertSame('pass', $this->checkStatus($result, 'title'));
        $this->assertSame('pass', $this->checkStatus($result, 'h1'));
        $this->assertSame('pass', $this->checkStatus($result, 'schema'));
    }

    public function test_bare_page_fails_core_checks(): void
    {
        $result = (new SeoAnalyzer)->analyze('<html><body><h1>a</h1><h1>b</h1><img src="x.jpg"></body></html>', 'https://site.example/Page_1.php', ['indexable' => false]);

        $this->assertLessThan(40, $result['score']);
        $this->assertSame('fail', $this->checkStatus($result, 'title'));
        $this->assertNotSame('pass', $this->checkStatus($result, 'h1'));
        $this->assertNotSame('pass', $this->checkStatus($result, 'url'));
    }
}
