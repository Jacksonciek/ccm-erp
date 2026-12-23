@if ($paginator->hasPages())
<nav class="act" style="margin-top:1.6rem;align-items:center" aria-label="Halaman"><span class="muted">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>
@if (! $paginator->onFirstPage())<a class="btn sm" href="{{ $paginator->previousPageUrl() }}">Lebih baru</a>@endif
@if ($paginator->hasMorePages())<a class="btn sm" href="{{ $paginator->nextPageUrl() }}">Lebih lama</a>@endif</nav>
@endif
