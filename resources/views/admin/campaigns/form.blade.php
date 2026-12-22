@extends('layouts.admin')
@section('title', $campaign->exists ? $campaign->subject : 'New email')

@section('content')
<p><a href="{{ route('admin.campaigns.index') }}">← All emails</a></p>
@php($locked = $campaign->exists && $campaign->status !== 'draft')
<div class="form-layout">
    <form method="post" class="form-main panel" action="{{ $campaign->exists ? route('admin.campaigns.update', $campaign) : route('admin.campaigns.store') }}">
        @csrf
        @if($campaign->exists) @method('PUT') @endif
        <label>Subject * <input name="subject" value="{{ old('subject', $campaign->subject) }}" required maxlength="150" @disabled($locked)></label>
        <label>Body * <small>HTML allowed (h2, p, a, strong, ul, img…)</small>
            <textarea name="body" rows="16" class="code" required dir="auto" @disabled($locked)>{{ old('body', $campaign->body) }}</textarea></label>
        @unless($locked)<button class="btn btn-primary" type="submit">Save draft</button>@endunless
    </form>

    @if($campaign->exists)
    <aside class="form-side">
        <form method="post" class="panel" action="{{ route('admin.campaigns.test', $campaign) }}">
            @csrf
            <h3>Send a test</h3>
            <label>Email <input type="email" name="email" value="{{ auth()->user()->email }}" required></label>
            <button class="btn btn-block" type="submit">Send test</button>
        </form>
        @unless($locked)
        <form method="post" class="panel" action="{{ route('admin.campaigns.send', $campaign) }}">
            @csrf
            <h3>Send to all subscribers</h3>
            <button class="btn btn-primary btn-block" type="submit" data-confirm="Send this email to all active subscribers now?">📣 Send now</button>
        </form>
        @else
            <div class="panel"><p>Status: <strong>{{ ucfirst($campaign->status) }}</strong> · {{ $campaign->recipients_count }} recipients</p></div>
        @endunless
        <form method="post" action="{{ route('admin.campaigns.destroy', $campaign) }}" class="panel">
            @csrf @method('DELETE')
            <button class="btn btn-danger btn-block" type="submit" data-confirm="Delete this email?">Delete</button>
        </form>
    </aside>
    @endif
</div>
@endsection
