@extends('layouts.admin')
@section('title', 'Subscribers')
@section('actions')
    <a class="btn" href="{{ route('admin.subscribers.export', request()->query()) }}">⤓ Export CSV</a>
    <a class="btn btn-primary" href="{{ route('admin.campaigns.create', ['latest' => 1]) }}">📣 Announce new releases</a>
@endsection

@section('content')
<div class="stats">
    <div class="stat"><span class="stat-label">Active subscribers</span><strong class="stat-value">{{ $stats['active'] }}</strong></div>
    <div class="stat"><span class="stat-label">With email</span><strong class="stat-value">{{ $stats['emails'] }}</strong></div>
    <div class="stat"><span class="stat-label">With phone / WhatsApp</span><strong class="stat-value">{{ $stats['phones'] }}</strong></div>
    <div class="stat"><span class="stat-label">New this week</span><strong class="stat-value">{{ $stats['week'] }}</strong></div>
</div>

<form class="filters" method="get">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Email, phone or name…">
    <select name="has"><option value="">Email or phone</option><option value="email" @selected(request('has') === 'email')>Has email</option><option value="phone" @selected(request('has') === 'phone')>Has phone</option></select>
    <select name="status"><option value="">Any status</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="inactive" @selected(request('status') === 'inactive')>Unsubscribed</option></select>
    <button class="btn" type="submit">Filter</button>
</form>

<div class="table-wrap">
<table class="table">
    <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Source</th><th>Status</th><th>Joined</th><th></th></tr></thead>
    <tbody>
    @forelse($subscribers as $s)
        <tr>
            <td>{{ $s->name ?: '—' }}</td>
            <td>{{ $s->email ?: '—' }}</td>
            <td dir="ltr">@if($s->phone){{ $s->phone }} <a href="https://wa.me/{{ preg_replace('/\D/', '', $s->phone) }}" target="_blank" rel="noopener" title="WhatsApp">💬</a>@else — @endif</td>
            <td class="small">{{ $s->source }}</td>
            <td>@if($s->is_active)<span class="status status-on">Active</span>@else<span class="status">Unsubscribed</span>@endif</td>
            <td class="small">{{ $s->created_at->format('Y-m-d') }}</td>
            <td class="actions">
                <form method="post" action="{{ route('admin.subscribers.toggle', $s) }}" class="inline">@csrf @method('PATCH')<button class="linklike" type="submit">{{ $s->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                <form method="post" action="{{ route('admin.subscribers.destroy', $s) }}" class="inline">@csrf @method('DELETE')<button class="linklike danger" type="submit" data-confirm="Delete this subscriber (GDPR erase)?">Delete</button></form>
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">No subscribers yet. The signup form is in the site footer and in a popup shown once to new visitors.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
{{ $subscribers->links('admin.partials.pagination') }}
<p class="muted small">Emails are sent from “Send updates”. For SMS/WhatsApp broadcasts, export the CSV and import it into your SMS or WhatsApp Business provider. Only contact people who gave consent (recorded with date).</p>
@endsection
