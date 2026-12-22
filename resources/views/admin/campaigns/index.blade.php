@extends('layouts.admin')
@section('title', 'Send updates')
@section('actions')
    <a class="btn" href="{{ route('admin.campaigns.create', ['latest' => 1]) }}">✨ New releases email</a>
    <a class="btn btn-primary" href="{{ route('admin.campaigns.create') }}">+ New email</a>
@endsection

@section('content')
<div class="alert alert-info">Emails go to <strong>{{ $audience }}</strong> active subscribers with an email address. Each email includes a one-click unsubscribe link. Sending runs in the background: keep <code>php artisan queue:work</code> running (see README).</div>
<table class="table">
    <thead><tr><th>Subject</th><th>Status</th><th class="num">Recipients</th><th>Sent</th><th></th></tr></thead>
    <tbody>
    @forelse($campaigns as $c)
        <tr>
            <td><a href="{{ route('admin.campaigns.edit', $c) }}">{{ $c->subject }}</a></td>
            <td><span @class(['status', 'status-on' => $c->status === 'sent'])>{{ ucfirst($c->status) }}</span></td>
            <td class="num">{{ $c->recipients_count }}</td>
            <td class="small">{{ $c->sent_at?->format('Y-m-d H:i') ?? '—' }}</td>
            <td class="actions"><a href="{{ route('admin.campaigns.edit', $c) }}">{{ $c->status === 'draft' ? 'Edit' : 'View' }}</a></td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">No emails yet.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $campaigns->links('admin.partials.pagination') }}
@endsection
