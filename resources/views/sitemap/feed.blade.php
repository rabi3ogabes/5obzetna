{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title>{{ $site['site_name'] }}</title>
    <link>{{ route('home') }}</link>
    <description>{{ $site['site_description'] }}</description>
    <language>{{ app()->getLocale() }}</language>
    <atom:link href="{{ route('feed') }}" rel="self" type="application/rss+xml"/>
@foreach($movies as $m)
    <item>
        <title>{{ $m->title }}{{ $m->year ? ' ('.$m->year.')' : '' }}</title>
        <link>{{ $m->url() }}</link>
        <guid isPermaLink="true">{{ $m->url() }}</guid>
        <pubDate>{{ ($m->published_at ?? $m->created_at)->toRfc2822String() }}</pubDate>
        <description>{{ $m->summary(300) }}</description>
        @if($m->poster)<enclosure url="{{ $m->posterUrl() }}" type="image/jpeg" length="0"/>@endif
    </item>
@endforeach
</channel>
</rss>
