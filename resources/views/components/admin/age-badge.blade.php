{{-- Ancienneté d'un dossier. `target` : délai cible en heures ; null = [à fournir] par l'OIC, donc sans alerte. --}}
@props(['since', 'target' => null])
@if ($since)
    @php($late = $target !== null && $since->copy()->addHours($target)->isPast())
    <span {{ $attributes->class(['tabular-nums whitespace-nowrap', 'font-semibold text-error' => $late]) }} title="{{ \App\Support\DisplayDate::format($since, 'DD/MM/YYYY HH:mm') }}">
        {{ $since->copy()->locale('fr')->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}@if ($late)<span class="sr-only"> (délai dépassé)</span>@endif
    </span>
@else
    <span class="text-base-content/60">—</span>
@endif
