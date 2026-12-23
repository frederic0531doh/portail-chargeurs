{{-- Sous-menu de l'Observatoire. `current` : publications, indicators ou import. --}}
<nav aria-label="Rubriques de l’Observatoire" class="overflow-x-auto">
    <div class="tabs tabs-box min-w-max">
        @foreach (['publications' => ['Publications', route('admin.observatory.index')], 'indicators' => ['Indicateurs', route('admin.observatory.indicators.index')], 'import' => ['Import CSV', route('admin.observatory.indicators.import')]] as $key => [$label, $url])
            @continue($key === 'import' && ! auth()->user()->can('import', App\Models\Indicator::class))
            <a href="{{ $url }}" @class(['tab', 'tab-active font-semibold' => $current === $key]) @if ($current === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </div>
</nav>
