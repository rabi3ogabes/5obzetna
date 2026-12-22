@if ($paginator->hasPages())
<nav class="pager">
    @if($paginator->previousPageUrl())<a href="{{ $paginator->previousPageUrl() }}">← Prev</a>@endif
    <span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
    @if($paginator->nextPageUrl())<a href="{{ $paginator->nextPageUrl() }}">Next →</a>@endif
</nav>
@endif
