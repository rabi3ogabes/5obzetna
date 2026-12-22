@extends('layouts.admin')
@section('title', 'Categories')
@section('actions')<a class="btn btn-primary" href="{{ route('admin.categories.create') }}">+ Add category</a>@endsection

@section('content')
<div class="table-wrap">
<table class="table">
    <thead><tr><th>Order</th><th>Name</th><th>Slug</th><th class="num">Titles</th><th>Menu</th><th>Home row</th><th>Active</th><th>SEO</th><th></th></tr></thead>
    <tbody>
    @foreach($categories as $c)
        <tr>
            <td>{{ $c->sort_order }}</td>
            <td><a href="{{ route('admin.categories.edit', $c) }}"><strong>{{ $c->name }}</strong></a></td>
            <td class="small" dir="auto">{{ $c->slug }}</td>
            <td class="num">{{ $c->movies_count }}</td>
            <td>{{ $c->show_in_menu ? '✔' : '–' }}</td>
            <td>{{ $c->show_on_home ? '✔' : '–' }}</td>
            <td>{{ $c->is_active ? '✔' : '–' }}</td>
            <td>@if($c->seoAudit)<a href="{{ route('admin.seo.show', $c->seoAudit) }}">@include('admin.partials.score', ['score' => $c->seoAudit->score])</a>@else – @endif</td>
            <td class="actions">@if($c->is_active)<a href="{{ $c->url() }}" target="_blank" rel="noopener">↗</a>@endif <a href="{{ route('admin.categories.edit', $c) }}">Edit</a></td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@endsection
