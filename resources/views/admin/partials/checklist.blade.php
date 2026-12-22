<ul class="checklist @if($compact ?? false) compact @endif">
    @foreach(collect($checks)->sortBy(fn ($c) => ['fail' => 0, 'warn' => 1, 'pass' => 2][$c['status']] ?? 3) as $c)
        <li class="ck ck-{{ $c['status'] }}">
            <span class="ck-icon" aria-hidden="true">{{ ['pass' => '✔', 'warn' => '!', 'fail' => '✕'][$c['status']] ?? '?' }}</span>
            <div><strong>{{ $c['label'] }}</strong><p>{{ $c['message'] }}</p></div>
        </li>
    @endforeach
</ul>
