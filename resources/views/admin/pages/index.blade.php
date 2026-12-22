@extends('layouts.admin')
@section('title', 'Pages')
@section('actions')<a class="btn btn-primary" href="{{ route('admin.pages.create') }}">+ Add page</a>@endsection

@section('content')
<p class="muted">Policy and information pages (privacy, terms, DMCA, cookies, about…). Pages marked “footer” are linked in the site footer.</p>
<table class="table">
    <thead><tr><th>Title</th><th>URL</th><th>Status</th><th>Footer</th><th>Updated</th><th>SEO</th><th></th></tr></thead>
    <tbody>
    @foreach($pages as $p)
        <tr>
            <td><a href="{{ route('admin.pages.edit', $p) }}"><strong>{{ $p->title }}</strong></a></td>
            <td class="small">/page/{{ $p->slug }}</td>
            <td>{{ $p->is_published ? 'Published' : 'Draft' }}</td>
            <td>{{ $p->show_in_footer ? '✔' : '–' }}</td>
            <td class="small">{{ $p->updated_at->diffForHumans() }}</td>
            <td>@if($p->seoAudit)<a href="{{ route('admin.seo.show', $p->seoAudit) }}">@include('admin.partials.score', ['score' => $p->seoAudit->score])</a>@else – @endif</td>
            <td class="actions">@if($p->is_published)<a href="{{ $p->url() }}" target="_blank" rel="noopener">↗</a>@endif <a href="{{ route('admin.pages.edit', $p) }}">Edit</a></td>
        </tr>
    @endforeach
    </tbody>
</table>
@endsection
