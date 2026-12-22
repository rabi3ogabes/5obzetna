@extends('layouts.admin')
@section('title', 'My account')

@section('content')
<form method="post" action="{{ route('admin.profile.update') }}" class="panel narrow-form">
    @csrf @method('PUT')
    <label>Name <input name="name" value="{{ old('name', auth()->user()->name) }}" required></label>
    <label>Email <input type="email" name="email" value="{{ old('email', auth()->user()->email) }}" required></label>
    <hr>
    <label>New password <small>min 10 chars, upper & lower case and a number; leave empty to keep</small><input type="password" name="password" autocomplete="new-password"></label>
    <label>Confirm new password <input type="password" name="password_confirmation" autocomplete="new-password"></label>
    <hr>
    <label>Current password * <input type="password" name="current_password" required autocomplete="current-password"></label>
    <button class="btn btn-primary" type="submit">Update account</button>
    <p class="small muted">Last login: {{ auth()->user()->last_login_at?->format('Y-m-d H:i') ?? '—' }}</p>
</form>
@endsection
