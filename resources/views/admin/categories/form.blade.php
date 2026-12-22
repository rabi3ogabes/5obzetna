@extends('layouts.admin')
@section('title', $category->exists ? 'Edit category: '.$category->name : 'Add category')

@section('content')
<form method="post" class="form-layout" action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}">
    @csrf
    @if($category->exists) @method('PUT') @endif
    <div class="form-main">
        @include('admin.partials.ai-panel', ['target' => 'category'])

        <fieldset class="panel">
            <legend>Category</legend>
            <label>Name * <input name="name" value="{{ old('name', $category->name) }}" required maxlength="100" data-serp-source="title-fallback"></label>
            <label>URL slug <small>auto if empty</small><input name="slug" value="{{ old('slug', $category->slug) }}" maxlength="100" dir="auto"></label>
            <label>Description <small>shown at the top of the category page — helps it rank (aim for 2–4 sentences)</small>
                <textarea name="description" rows="4" maxlength="3000" data-serp-source="desc-fallback">{{ old('description', $category->description) }}</textarea></label>
        </fieldset>
        @include('admin.partials.seo-fields', ['model' => $category, 'previewUrl' => url('/category').'/'.($category->slug ?: '…')])
    </div>
    <aside class="form-side">
        <div class="panel sticky">
            <label class="switch"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $category->is_active))> Active</label>
            <label class="switch"><input type="checkbox" name="show_in_menu" value="1" @checked(old('show_in_menu', $category->show_in_menu))> Show in main menu</label>
            <label class="switch"><input type="checkbox" name="show_on_home" value="1" @checked(old('show_on_home', $category->show_on_home))> Row on home page</label>
            <label>Order <input type="number" name="sort_order" value="{{ old('sort_order', $category->sort_order ?? 0) }}" min="0"></label>
            <button class="btn btn-primary btn-block" type="submit">Save</button>
        </div>
    </aside>
</form>
@if($category->exists)
<form method="post" action="{{ route('admin.categories.destroy', $category) }}" class="danger-zone">
    @csrf @method('DELETE')
    <button class="btn btn-danger" type="submit" data-confirm="Delete this category? Titles are kept.">Delete category</button>
</form>
@endif
@endsection
