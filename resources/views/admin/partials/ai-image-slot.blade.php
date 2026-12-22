{{-- Where a generated image appears; its draft path is sent back with the form and moved into place on save. --}}
@php($draft = old('ai_'.$field))
@php($draftOk = \App\Services\Ai\ImageDrafts::owns($draft))
<div class="ai-slot" data-ai-slot="{{ $field }}" @if(! $draftOk) hidden @endif>
    <img class="preview" src="{{ $draftOk ? \Illuminate\Support\Facades\Storage::disk('public')->url($draft) : '' }}" alt="" data-ai-preview>
    <p class="small"><span class="tag-sm tag-imported">AI</span> New {{ $field }}, used when you click Save. <button type="button" class="linklike" data-ai-discard>Discard</button></p>
    <input type="hidden" name="ai_{{ $field }}" value="{{ $draftOk ? $draft : '' }}" data-ai-input>
</div>
