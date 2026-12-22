<div class="modal" id="subscribe-modal" role="dialog" aria-modal="true" aria-labelledby="subscribe-title" hidden>
    <div class="modal-backdrop" data-close></div>
    <div class="modal-box">
        <button type="button" class="modal-close icon-btn" aria-label="{{ __('Close') }}" data-close>✕</button>
        <div class="modal-icon" aria-hidden="true">🎬</div>
        <h2 id="subscribe-title">{{ __('Never miss a new release') }}</h2>
        <p>{{ __('Leave your email or WhatsApp number and we will notify you when new movies and episodes are added.') }}</p>
        @include('partials.subscribe-form', ['source' => 'popup'])
    </div>
</div>
