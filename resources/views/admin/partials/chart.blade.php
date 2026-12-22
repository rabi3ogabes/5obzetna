{{-- Server-rendered SVG chart (no JS library, CSP friendly). $daily = [[date, views, visitors], ...] --}}
@php
    $w = 800; $h = 220; $pad = 30;
    $max = max(4, (int) ceil($daily->max('views') / 4) * 4); // multiple of 4 → whole-number grid labels
    $n = max(1, $daily->count() - 1);
    $pt = fn ($i, $v) => round($pad + $i * ($w - 2 * $pad) / $n, 1).','.round($h - $pad - $v / $max * ($h - 2 * $pad), 1);
    $views = $daily->values()->map(fn ($d, $i) => $pt($i, $d['views']))->implode(' ');
    $visitors = $daily->values()->map(fn ($d, $i) => $pt($i, $d['visitors']))->implode(' ');
    $area = $pad.','.($h - $pad).' '.$views.' '.($w - $pad).','.($h - $pad);
    $step = max(1, (int) ceil($daily->count() / 8));
@endphp
<svg class="chart" viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-label="Views and visitors per day">
    @foreach([0, 0.25, 0.5, 0.75, 1] as $f)
        @php($y = round($h - $pad - $f * ($h - 2 * $pad), 1))
        <line x1="{{ $pad }}" x2="{{ $w - $pad }}" y1="{{ $y }}" y2="{{ $y }}" class="grid-line"/>
        <text x="{{ $pad - 6 }}" y="{{ $y + 4 }}" class="axis" text-anchor="end">{{ (int) round($max * $f) }}</text>
    @endforeach
    <polygon points="{{ $area }}" class="area"/>
    <polyline points="{{ $views }}" class="line-views"/>
    <polyline points="{{ $visitors }}" class="line-visitors"/>
    @foreach($daily->values() as $i => $d)
        @php([$x, $y] = explode(',', $pt($i, $d['views'])))
        <circle cx="{{ $x }}" cy="{{ $y }}" r="3" class="dot"><title>{{ $d['date'] }}: {{ $d['views'] }} views, {{ $d['visitors'] }} visitors</title></circle>
        @if($i % $step === 0)<text x="{{ $x }}" y="{{ $h - 8 }}" class="axis" text-anchor="middle">{{ \Illuminate\Support\Carbon::parse($d['date'])->format('d/m') }}</text>@endif
    @endforeach
</svg>
<div class="legend"><span class="lg-views">Page views</span><span class="lg-visitors">Unique visitors</span></div>
