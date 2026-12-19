{{-- Pages d'une liste (LengthAwarePaginator). Rien s'il n'y a qu'une page. --}}
@props(['paginator', 'label'])
@if ($paginator->hasPages())
    <nav class="pages" aria-label="{{ $label }}">
        <p class="ep-sm">{{ __('portail.pagination.range', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}</p>
        <div class="ep-chips">
            @if ($paginator->previousPageUrl())<a class="ep-chip" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('portail.pagination.previous') }}</a>@endif
            @foreach ($paginator->onEachSide(1)->linkCollection()->slice(1, -1) as $link)
                @if ($link['active'])
                    <span class="ep-chip ep-chip--dark" aria-current="page"><span class="sr-only">{{ __('portail.pagination.page') }} </span>{{ $link['label'] }}</span>
                @elseif ($link['url'])
                    <a class="ep-chip" href="{{ $link['url'] }}"><span class="sr-only">{{ __('portail.pagination.page') }} </span>{{ $link['label'] }}</a>
                @else
                    <span class="ep-chip" aria-hidden="true">…</span>
                @endif
            @endforeach
            @if ($paginator->nextPageUrl())<a class="ep-chip" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('portail.pagination.next') }}</a>@endif
        </div>
    </nav>
@endif
