@extends('layouts.admin')
@section('title', 'Messages & suggestions')

@section('content')
<nav class="seg">
    <a href="{{ route('admin.messages.index') }}" @class(['active' => ! request('type') && ! request('status')])>All</a>
    <a href="{{ route('admin.messages.index', ['status' => 'unread']) }}" @class(['active' => request('status') === 'unread'])>Unread</a>
    @foreach($types as $k => $v)<a href="{{ route('admin.messages.index', ['type' => $k]) }}" @class(['active' => request('type') === $k])>{{ $v }}</a>@endforeach
</nav>
<table class="table">
    <thead><tr><th>Type</th><th>From</th><th>Subject / message</th><th>Received</th><th></th></tr></thead>
    <tbody>
    @forelse($messages as $m)
        <tr @class(['unread' => ! $m->read_at])>
            <td><span class="tag-sm tag-{{ $m->type }}">{{ $types[$m->type] ?? $m->type }}</span></td>
            <td>{{ $m->name }}<br><span class="small muted">{{ $m->email }}</span></td>
            <td><a href="{{ route('admin.messages.show', $m) }}">{{ $m->subject ?: \Illuminate\Support\Str::limit($m->message, 90) }}</a></td>
            <td class="small">{{ $m->created_at->diffForHumans() }}</td>
            <td class="actions"><a href="{{ route('admin.messages.show', $m) }}">Open</a></td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">No messages.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $messages->links('admin.partials.pagination') }}
@endsection
