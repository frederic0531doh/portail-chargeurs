@props(['paginator'])
<nav aria-label="Pagination" {{ $attributes->class(['flex flex-wrap items-center justify-between gap-3']) }}>
    <p class="text-sm text-base-content/70">
        @if ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
            {{ $paginator->firstItem() }} à {{ $paginator->lastItem() }} sur {{ number_format($paginator->total(), 0, ',', "\u{202F}") }}
        @endif
    </p>
    <div class="join">
        @if ($paginator->onFirstPage())
            <span class="btn join-item btn-disabled" aria-disabled="true">Précédent</span>
        @else
            <a class="btn join-item" rel="prev" href="{{ $paginator->withQueryString()->previousPageUrl() }}">Précédent</a>
        @endif
        <span class="btn join-item pointer-events-none" aria-current="page">Page {{ $paginator->currentPage() }}</span>
        @if ($paginator->hasMorePages())
            <a class="btn join-item" rel="next" href="{{ $paginator->withQueryString()->nextPageUrl() }}">Suivant</a>
        @else
            <span class="btn join-item btn-disabled" aria-disabled="true">Suivant</span>
        @endif
    </div>
</nav>
