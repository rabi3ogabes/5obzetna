{{-- ✨ AI assistant: fills the surrounding form with Claude text and Nano Banana / Higgsfield images. Nothing is saved until the admin clicks Save. --}}
@php($aiText = \App\Support\AiSettings::enabled('ai_text_enabled'))
@php($aiImages = ($images ?? false) && \App\Support\AiSettings::enabled('ai_image_enabled'))
@if($aiText || $aiImages)
<fieldset class="panel ai-panel" data-ai="{{ $target }}" data-ai-text-url="{{ route('admin.ai.text') }}" data-ai-image-url="{{ route('admin.ai.image') }}">
    <legend>✨ AI assistant</legend>
    @if($aiText)
        @unless(\App\Support\AiSettings::secretSource('claude_key'))
            <p class="small muted">Add your Claude API key in <a href="{{ route('admin.ai.edit') }}">AI settings</a> to write text automatically.</p>
        @endunless
        <label>Notes for Claude <small>optional: story, genre, mood, what to highlight. Not saved.</small>
            <textarea rows="3" maxlength="3000" dir="auto" data-ai-notes placeholder="{{ $target === 'page' ? 'e.g. Privacy policy for a Tunisian streaming site: cookies, analytics, newsletter, contact form' : 'e.g. Tunisian family comedy, Ramadan series, 30 episodes, light and warm' }}"></textarea></label>
        <button type="button" class="btn" data-ai-write>✍ Write {{ $target === 'page' ? 'page content' : 'description' }} &amp; SEO with Claude</button>
    @endif
    @if($aiImages)
        <div class="ai-images">
            <label>Image prompt <small>leave empty to build it from the title and summary</small>
                <textarea rows="2" maxlength="2000" dir="auto" data-ai-prompt></textarea></label>
            <div class="ai-actions">
                <select data-ai-provider aria-label="Image provider">
                    @foreach(\App\Support\AiSettings::IMAGE_PROVIDERS as $id => $label)
                        <option value="{{ $id }}" @selected(\App\Support\AiSettings::get('ai_image_provider') === $id)>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="button" class="btn" data-ai-image="poster">🖼 Generate poster</button>
                <button type="button" class="btn" data-ai-image="backdrop">🖼 Generate backdrop</button>
            </div>
        </div>
    @endif
    <p class="ai-status small" data-ai-status role="status" aria-live="polite"></p>
</fieldset>
@endif
