<form class="subscribe-form" method="post" action="{{ route('subscribe') }}" data-subscribe>
    @csrf
    <input type="hidden" name="source" value="{{ $source ?? 'footer' }}">
    <input type="hidden" name="_started" value="{{ \App\Support\SpamGuard::stamp() }}">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <label class="sr-only" for="sub-email-{{ $source ?? 'f' }}">{{ __('Email') }}</label>
    <input id="sub-email-{{ $source ?? 'f' }}" type="email" name="email" placeholder="{{ __('Your email') }}" maxlength="150" autocomplete="email">
    <label class="sr-only" for="sub-phone-{{ $source ?? 'f' }}">{{ __('Phone (WhatsApp)') }}</label>
    <input id="sub-phone-{{ $source ?? 'f' }}" type="tel" name="phone" placeholder="{{ __('Phone / WhatsApp (optional)') }}" maxlength="30" autocomplete="tel" inputmode="tel" dir="ltr">
    <label class="check">
        <input type="checkbox" name="consent" value="1" required>
        <span>{{ __('I agree to receive updates. I can unsubscribe at any time.') }} <a href="{{ route('page.show', 'privacy-policy') }}">{{ __('Privacy policy') }}</a></span>
    </label>
    <button type="submit" class="btn btn-primary btn-block">{{ __('Subscribe') }}</button>
    <p class="form-msg" role="status" aria-live="polite"></p>
</form>
