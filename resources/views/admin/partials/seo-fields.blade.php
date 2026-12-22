{{-- SEO fields with live Google preview + character counters. --}}
<fieldset class="panel">
    <legend>SEO</legend>
    <div class="serp" data-serp>
        <div class="serp-url">{{ $previewUrl }}</div>
        <div class="serp-title" data-serp-title>{{ $model->meta_title ?: ($model->title ?? $model->name) }}</div>
        <div class="serp-desc" data-serp-desc>{{ $model->meta_description }}</div>
    </div>
    <label>Focus keyword <small>the main search phrase this page should rank for</small>
        <input name="focus_keyword" value="{{ old('focus_keyword', $model->focus_keyword) }}" maxlength="80">
    </label>
    <label>Meta title <small data-count-for="meta_title">0/60</small>
        <input name="meta_title" value="{{ old('meta_title', $model->meta_title) }}" maxlength="70" data-counter="60" data-serp-source="title" placeholder="Leave empty to generate automatically">
    </label>
    <label>Meta description <small data-count-for="meta_description">0/160</small>
        <textarea name="meta_description" rows="3" maxlength="170" data-counter="160" data-serp-source="desc" placeholder="Leave empty to use the summary">{{ old('meta_description', $model->meta_description) }}</textarea>
    </label>
</fieldset>

@if($model->exists && $model->relationLoaded('seoAudit') && $model->seoAudit)
<div class="panel">
    <div class="panel-head">
        <h2>SEO checklist @include('admin.partials.score', ['score' => $model->seoAudit->score])</h2>
        <a href="{{ route('admin.seo.show', $model->seoAudit) }}">Details</a>
    </div>
    @include('admin.partials.checklist', ['checks' => $model->seoAudit->checks, 'compact' => true])
</div>
@endif
