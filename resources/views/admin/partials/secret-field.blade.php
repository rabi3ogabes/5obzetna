{{-- A write-only API key field: the saved value is never sent to the browser. --}}
@php($info = $secrets[$name])
<label>{{ $label }}
    @if($info['source'] === 'saved')<small class="key-state ok">✔ saved ({{ $info['hint'] }})</small>
    @elseif($info['source'] === 'env')<small class="key-state ok">✔ from .env ({{ $info['hint'] }})</small>
    @else<small class="key-state">not set</small>@endif
    <input type="password" name="{{ $name }}" autocomplete="new-password" spellcheck="false" dir="ltr" maxlength="400"
           placeholder="{{ $info['source'] ? 'Leave empty to keep the current key' : ($placeholder ?? 'Paste the key') }}">
</label>
@if($info['source'] === 'saved')
    <label class="check small"><input type="checkbox" name="remove_{{ $name }}" value="1"> Delete the saved key</label>
@endif
