@if($score === null)
<span class="score score-none" title="Not scanned yet">–</span>
@else
@php($s = (int) $score)
@php($cls = $s >= 80 ? 'good' : ($s >= 50 ? 'ok' : 'bad'))
<span class="score score-{{ $cls }}" title="SEO score">{{ $s }}</span>
@endif
