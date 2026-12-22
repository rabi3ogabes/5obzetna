@extends('layouts.admin')
@section('title', 'Message from '.$message->name)

@section('content')
<p><a href="{{ route('admin.messages.index') }}">← All messages</a></p>
<div class="panel narrow-form">
    <ul class="kv">
        <li><span>Type</span><strong>{{ \App\Models\ContactMessage::TYPES[$message->type] ?? $message->type }}</strong></li>
        <li><span>Name</span><strong>{{ $message->name }}</strong></li>
        <li><span>Email</span><strong><a href="mailto:{{ $message->email }}">{{ $message->email }}</a></strong></li>
        @if($message->phone)<li><span>Phone</span><strong><a href="tel:{{ $message->phone }}">{{ $message->phone }}</a> · <a href="https://wa.me/{{ preg_replace('/\D/', '', $message->phone) }}" target="_blank" rel="noopener">WhatsApp</a></strong></li>@endif
        @if($message->subject)<li><span>Subject</span><strong>{{ $message->subject }}</strong></li>@endif
        <li><span>Received</span><strong>{{ $message->created_at->format('Y-m-d H:i') }}</strong></li>
    </ul>
    <div class="message-body" dir="auto">{{ $message->message }}</div>
    <p>
        <a class="btn btn-primary" href="mailto:{{ $message->email }}?subject={{ rawurlencode('Re: '.($message->subject ?: 'your message')) }}">Reply by email</a>
        @if($message->type === 'suggestion')<a class="btn" href="{{ route('admin.movies.create') }}">+ Add the suggested title</a>@endif
    </p>
</div>
<form method="post" action="{{ route('admin.messages.destroy', $message) }}" class="danger-zone">
    @csrf @method('DELETE')
    <button class="btn btn-danger" type="submit" data-confirm="Delete this message?">Delete</button>
</form>
@endsection
