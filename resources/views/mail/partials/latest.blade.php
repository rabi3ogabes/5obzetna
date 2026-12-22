<h2>{{ __('New on our site this week') }}</h2>
<p>{{ __('Here are the latest movies and series we added for you:') }}</p>
<ul>
@foreach($movies as $m)
    <li><a href="{{ $m->url() }}"><strong>{{ $m->title }}</strong></a>@if($m->year) ({{ $m->year }})@endif — {{ $m->summary(120) }}</li>
@endforeach
</ul>
<p><a href="{{ url('/') }}">{{ __('Watch now') }}</a></p>
