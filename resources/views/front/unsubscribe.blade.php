@extends('layouts.app')

@section('content')
<div class="narrow">
    <h1>{{ __('Unsubscribe') }}</h1>
    @if($subscriber->is_active)
        <p>{{ __('Do you want to stop receiving updates at :c?', ['c' => $subscriber->email ?? $subscriber->phone]) }}</p>
        <form method="post" action="{{ route('unsubscribe.confirm', $subscriber->unsubscribe_token) }}">
            @csrf
            <button class="btn btn-primary" type="submit">{{ __('Yes, unsubscribe me') }}</button>
        </form>
    @else
        <p>{{ __('You are already unsubscribed.') }}</p>
    @endif
</div>
@endsection
