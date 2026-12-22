{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach($files as $f)
    <sitemap>
        <loc>{{ $f['loc'] }}</loc>
        <lastmod>{{ \Illuminate\Support\Carbon::parse($f['lastmod'])->toAtomString() }}</lastmod>
    </sitemap>
@endforeach
</sitemapindex>
