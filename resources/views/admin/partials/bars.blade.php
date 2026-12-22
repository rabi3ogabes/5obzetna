@php($max = max(1, $rows->max('views') ?? 1))
@if($rows->isEmpty())
    <p class="muted">{{ $empty }}</p>
@else
<ul class="bars">
    @foreach($rows as $r)
        <li>
            <span class="bar-label">{{ $r->label }}</span>
            <meter min="0" max="{{ $max }}" value="{{ $r->views }}"></meter>
            <span class="bar-num">{{ $r->views }}</span>
        </li>
    @endforeach
</ul>
@endif
