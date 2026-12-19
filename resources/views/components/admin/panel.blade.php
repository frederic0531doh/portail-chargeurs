{{-- Bloc d'une fiche ou du tableau de bord. --}}
@props(['title' => null])
<section {{ $attributes->class(['card min-w-0 border border-base-300 bg-base-100']) }}>
    <div class="card-body min-w-0 gap-4">
        @if ($title)
            <h2 class="text-xl font-semibold">{{ $title }}</h2>
        @endif
        {{ $slot }}
    </div>
</section>
