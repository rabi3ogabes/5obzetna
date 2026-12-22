@extends('layouts.admin')
@section('title', $page->exists ? 'Edit page: '.$page->title : 'Add page')

@section('content')
<form method="post" class="form-layout" action="{{ $page->exists ? route('admin.pages.update', $page) : route('admin.pages.store') }}">
    @csrf
    @if($page->exists) @method('PUT') @endif
    <div class="form-main">
        @include('admin.partials.ai-panel', ['target' => 'page'])

        <fieldset class="panel">
            <legend>Page</legend>
            <label>Title * <input name="title" value="{{ old('title', $page->title) }}" required maxlength="150" data-serp-source="title-fallback"></label>
            <label>URL slug <input name="slug" value="{{ old('slug', $page->slug) }}" maxlength="100" dir="auto"></label>
            <label>Content <small>HTML: &lt;h2&gt;, &lt;p&gt;, &lt;ul&gt;, &lt;a&gt;, &lt;strong&gt;… Scripts and styles are removed automatically.</small>
                <textarea name="content" rows="22" class="code" dir="auto">{{ old('content', $page->content) }}</textarea></label>
        </fieldset>
        @include('admin.partials.seo-fields', ['model' => $page, 'previewUrl' => url('/page').'/'.($page->slug ?: '…')])
    </div>
    <aside class="form-side">
        <div class="panel sticky">
            <label class="switch"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $page->is_published))> Published</label>
            <label class="switch"><input type="checkbox" name="show_in_footer" value="1" @checked(old('show_in_footer', $page->show_in_footer))> Link in footer</label>
            <label>Order <input type="number" name="sort_order" value="{{ old('sort_order', $page->sort_order ?? 0) }}" min="0"></label>
            <button class="btn btn-primary btn-block" type="submit">Save</button>
        </div>
    </aside>
</form>
@if($page->exists)
<form method="post" action="{{ route('admin.pages.destroy', $page) }}" class="danger-zone">
    @csrf @method('DELETE')
    <button class="btn btn-danger" type="submit" data-confirm="Delete this page?">Delete page</button>
</form>
@endif
@endsection
