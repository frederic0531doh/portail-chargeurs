{{-- Historique des statuts (trait HasStatus). Charger `statusHistories.user` dans le contrôleur. --}}
@props(['record', 'title' => 'Historique'])
@php($enum = $record->currentStatus()::class)
<x-admin.panel :title="$title" {{ $attributes }}>
    @if ($record->statusHistories->isEmpty())
        <p class="text-base-content/70">Aucun changement de statut enregistré.</p>
    @else
        <ol class="timeline timeline-vertical timeline-compact">
            @foreach ($record->statusHistories as $history)
                @php($to = $enum::tryFrom($history->to))
                @php($from = $history->from ? $enum::tryFrom($history->from) : null)
                <li>
                    @unless ($loop->first)<hr>@endunless
                    <div class="timeline-middle"><span class="status status-primary" aria-hidden="true"></span></div>
                    <div class="timeline-end min-w-0 py-2 pl-2">
                        <time class="text-sm text-base-content/70" datetime="{{ $history->created_at->toIso8601String() }}">{{ \App\Support\DisplayDate::format($history->created_at, 'DD/MM/YYYY HH:mm') }}</time>
                        <p>@if ($from){{ $from->label() }} → @endif<strong>{{ $to?->label() ?? $history->to }}</strong></p>
                        <p class="text-sm text-base-content/70">{{ $history->user?->name ?? 'Système' }}</p>
                        @if ($history->comment)
                            <p class="mt-1 break-words whitespace-pre-line">{{ $history->comment }}</p>
                        @endif
                    </div>
                    @unless ($loop->last)<hr>@endunless
                </li>
            @endforeach
        </ol>
    @endif
</x-admin.panel>
