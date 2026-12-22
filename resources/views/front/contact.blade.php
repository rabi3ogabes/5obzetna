@extends('layouts.app')

@section('content')
@include('partials.breadcrumbs')
<div class="contact-layout">
    <section>
        <header class="page-head">
            <h1>{{ __('Contact us & suggestions') }}</h1>
            <p class="page-lead">{{ __('Have a question, want to suggest a movie or series, or found a broken link? Send us a message — we read everything.') }}</p>
        </header>

        <form class="form card-form" method="post" action="{{ route('contact.store') }}" novalidate>
            @csrf
            <input type="hidden" name="_started" value="{{ $formStarted }}">
            <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

            <fieldset class="type-switch">
                <legend class="label">{{ __('What is it about?') }}</legend>
                @foreach(\App\Models\ContactMessage::TYPES as $key => $label)
                    <label class="pill"><input type="radio" name="type" value="{{ $key }}" @checked(old('type', $type) === $key)><span>{{ __($label) }}</span></label>
                @endforeach
            </fieldset>

            <div class="form-row">
                <div class="field">
                    <label for="name">{{ __('Name') }} *</label>
                    <input id="name" name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name" @error('name') aria-invalid="true" @enderror>
                    @error('name')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="email">{{ __('Email') }} *</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required maxlength="150" autocomplete="email" dir="ltr" @error('email') aria-invalid="true" @enderror>
                    @error('email')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="form-row">
                <div class="field">
                    <label for="phone">{{ __('Phone (optional)') }}</label>
                    <input id="phone" type="tel" name="phone" value="{{ old('phone') }}" maxlength="30" autocomplete="tel" dir="ltr" inputmode="tel">
                    @error('phone')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="subject">{{ __('Subject / title of the movie') }}</label>
                    <input id="subject" name="subject" value="{{ old('subject') }}" maxlength="150">
                    @error('subject')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="field">
                <label for="message">{{ __('Message') }} *</label>
                <textarea id="message" name="message" rows="6" required minlength="10" maxlength="5000" @error('message') aria-invalid="true" @enderror>{{ old('message') }}</textarea>
                @error('message')<p class="error">{{ $message }}</p>@enderror
            </div>
            <label class="check">
                <input type="checkbox" name="subscribe" value="1" @checked(old('subscribe'))>
                <span>{{ __('Also notify me about new releases') }}</span>
            </label>
            <button type="submit" class="btn btn-primary btn-lg">{{ __('Send message') }}</button>
        </form>
    </section>

    <aside class="contact-aside">
        <div class="info-card">
            <h2 class="h3">{{ __('Suggest a movie') }}</h2>
            <p>{{ __('Tell us the title and year of the movie or series you want to watch. The most requested titles are added first.') }}</p>
        </div>
        <div class="info-card">
            <h2 class="h3">{{ __('Copyright') }}</h2>
            <p>{{ __('If you own the rights to content on this site and want it removed, please read our DMCA policy.') }}</p>
            <a href="{{ route('page.show', 'dmca') }}">{{ __('DMCA policy') }} ‹</a>
        </div>
        @if($settings['contact_email'])
        <div class="info-card">
            <h2 class="h3">{{ __('Email') }}</h2>
            <p dir="ltr">{{ $settings['contact_email'] }}</p>
        </div>
        @endif
    </aside>
</div>
@endsection
