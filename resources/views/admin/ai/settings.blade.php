@extends('layouts.admin')
@section('title', 'AI content')

@section('content')
<div class="stats">
    <div class="stat"><span class="stat-label">AI requests (30 days)</span><span class="stat-value">{{ number_format($usage['requests']) }}</span></div>
    <div class="stat"><span class="stat-label">Images generated</span><span class="stat-value">{{ number_format($usage['images']) }}</span></div>
    <div class="stat"><span class="stat-label">Claude tokens in / out</span><span class="stat-value">{{ number_format($usage['input_tokens']) }} / {{ number_format($usage['output_tokens']) }}</span></div>
    <div class="stat"><span class="stat-label">Failed requests</span><span class="stat-value">{{ number_format($usage['failed']) }}</span></div>
</div>

<form method="post" action="{{ route('admin.ai.update') }}" class="form-layout" autocomplete="off">
    @csrf @method('PUT')
    <div class="form-main">
        <fieldset class="panel">
            <legend>✍ Text — Claude API</legend>
            <p class="small muted">Writes descriptions, page content and SEO meta tags in Arabic, straight into the movie, page and category forms. You review the text and click Save; nothing is published automatically.
                Get a key in the <a href="https://platform.claude.com/settings/keys" target="_blank" rel="noopener">Claude Console</a>.</p>
            @include('admin.partials.secret-field', ['name' => 'claude_key', 'label' => 'Claude API key', 'placeholder' => 'sk-ant-…'])
            <div class="row-2">
                <label>Model
                    <select name="ai_claude_model">@foreach(\App\Support\AiSettings::CLAUDE_MODELS as $id => $label)<option value="{{ $id }}" @selected(old('ai_claude_model', $ai['ai_claude_model']) === $id)>{{ $label }}</option>@endforeach</select>
                </label>
                <label>Effort <small>how much Claude thinks before writing</small>
                    <select name="ai_claude_effort">@foreach(\App\Support\AiSettings::EFFORTS as $id => $label)<option value="{{ $id }}" @selected(old('ai_claude_effort', $ai['ai_claude_effort']) === $id)>{{ $label }}</option>@endforeach</select>
                </label>
            </div>
            <label>House style <small>tone, audience, words to use or avoid — added to every request</small>
                <textarea name="ai_writing_instructions" rows="3" maxlength="2000" dir="auto">{{ old('ai_writing_instructions', $ai['ai_writing_instructions']) }}</textarea></label>
            <button class="btn btn-sm" type="submit" form="test-claude" @disabled(! $secrets['claude_key']['source'])>Test connection</button>
        </fieldset>

        <fieldset class="panel">
            <legend>🖼 Images</legend>
            <label>Default image provider
                <select name="ai_image_provider">@foreach(\App\Support\AiSettings::IMAGE_PROVIDERS as $id => $label)<option value="{{ $id }}" @selected(old('ai_image_provider', $ai['ai_image_provider']) === $id)>{{ $label }}</option>@endforeach</select>
            </label>
            <label>Image style <small>added to every image prompt</small>
                <textarea name="ai_image_style" rows="3" maxlength="1000" dir="ltr">{{ old('ai_image_style', $ai['ai_image_style']) }}</textarea></label>
        </fieldset>

        <fieldset class="panel">
            <legend>🍌 Nano Banana — Google Gemini API</legend>
            <p class="small muted">Get a key in <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">Google AI Studio</a>. Image models need billing enabled on the Google project.</p>
            @include('admin.partials.secret-field', ['name' => 'gemini_key', 'label' => 'Gemini API key', 'placeholder' => 'AIza…'])
            <label>Model ID <small>copy the exact ID of the Nano Banana version you want from Google AI Studio</small>
                <input name="ai_nano_banana_model" value="{{ old('ai_nano_banana_model', $ai['ai_nano_banana_model']) }}" list="nano-models" maxlength="100" dir="ltr" required>
                <datalist id="nano-models">@foreach(\App\Support\AiSettings::NANO_BANANA_MODELS as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</datalist>
            </label>
            <button class="btn btn-sm" type="submit" form="test-nano" @disabled(! $secrets['gemini_key']['source'])>Test connection</button>
        </fieldset>

        <fieldset class="panel">
            <legend>✦ Higgsfield API</legend>
            <p class="small muted">Create an API key and secret in <a href="https://cloud.higgsfield.ai/" target="_blank" rel="noopener">Higgsfield Cloud</a>.
                The Higgsfield <em>MCP</em> connector is for chat apps such as Claude; this website talks to the same account through the API key below.</p>
            <div class="row-2">
                @include('admin.partials.secret-field', ['name' => 'higgsfield_key', 'label' => 'API key'])
                <div>@include('admin.partials.secret-field', ['name' => 'higgsfield_secret', 'label' => 'API secret'])</div>
            </div>
            <label>Model path <small>the Higgsfield model to call, e.g. bytedance/seedream/v4/text-to-image</small>
                <input name="ai_higgsfield_model" value="{{ old('ai_higgsfield_model', $ai['ai_higgsfield_model']) }}" maxlength="150" dir="ltr" required></label>
            <label>Extra arguments <small>JSON sent with every request (prompt and aspect_ratio are added automatically)</small>
                <textarea name="ai_higgsfield_arguments" rows="2" class="code" dir="ltr" maxlength="2000">{{ old('ai_higgsfield_arguments', $ai['ai_higgsfield_arguments']) }}</textarea></label>
            <p class="small muted">Higgsfield has no free connection check: generate one image from a movie form to test it.</p>
        </fieldset>

        <div class="panel">
            <div class="panel-head"><h2>Recent AI requests</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>When</th><th>Provider</th><th>For</th><th>Result</th><th class="num">Time</th></tr></thead>
                    <tbody>
                    @forelse($recent as $g)
                        <tr>
                            <td class="small">{{ $g->created_at->diffForHumans() }}<br><span class="muted">{{ $g->user?->name }}</span></td>
                            <td class="small">{{ $g->provider }}<br><span class="muted">{{ $g->model }}</span></td>
                            <td class="small">{{ $g->target }}<br><span class="muted" dir="auto">{{ \Illuminate\Support\Str::limit($g->subject, 60) }}</span></td>
                            <td class="small">@if($g->success)<span class="tag-sm tag-imported">OK</span>@if($g->output_tokens) <span class="muted">{{ number_format($g->input_tokens) }}→{{ number_format($g->output_tokens) }} tok</span>@endif
                                @else<span class="tag-sm tag-failed">Failed</span> <span class="muted">{{ \Illuminate\Support\Str::limit($g->error, 90) }}</span>@endif</td>
                            <td class="num small">{{ $g->duration_ms ? number_format($g->duration_ms / 1000, 1).'s' : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">No AI requests yet. Open a movie, page or category and use the ✨ AI assistant panel.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <aside class="form-side">
        <div class="panel sticky">
            <label class="switch"><input type="checkbox" name="ai_text_enabled" value="1" @checked($ai['ai_text_enabled'] === '1')> Text generation (Claude)</label>
            <label class="switch"><input type="checkbox" name="ai_image_enabled" value="1" @checked($ai['ai_image_enabled'] === '1')> Image generation</label>
            <button class="btn btn-primary btn-block" type="submit">Save AI settings</button>
            <p class="small muted">API keys are stored encrypted with your APP_KEY and are never shown again after saving. If you change APP_KEY, enter the keys again.</p>
        </div>
        <div class="panel small">
            <h3>Costs</h3>
            <p class="muted">Every request is billed by the provider to your own account. Requests are limited to 10 per minute and 300 per day for each admin.</p>
            <h3>How to use</h3>
            <ol class="muted">
                <li>Save your keys here.</li>
                <li>Open a movie, page or category.</li>
                <li>Type the title and a few notes in the ✨ AI assistant panel.</li>
                <li>Review the text and images, then click Save.</li>
            </ol>
        </div>
    </aside>
</form>

<form method="post" action="{{ route('admin.ai.test', 'claude') }}" id="test-claude">@csrf</form>
<form method="post" action="{{ route('admin.ai.test', 'nano_banana') }}" id="test-nano">@csrf</form>
@endsection
