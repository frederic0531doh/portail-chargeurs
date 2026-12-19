{{--
    Statut d'un dossier ou d'une pièce (App\Enums\Contracts\Status). Seule correspondance entre color()
    et DaisyUI. `error` est prévu pour les refus et les échecs, si le domaine l'ajoute.
--}}
@props(['status'])
@php
    [$badge, $dot] = match ($status->color()) {
        'ok' => ['badge-success', 'status-success'],
        'wait' => ['badge-warning', 'status-warning'],
        'info' => ['badge-info', 'status-info'],
        'error' => ['badge-error', 'status-error'],
        default => ['badge-neutral', 'status-neutral'],
    };
@endphp
<span {{ $attributes->class(['badge badge-soft text-base-content whitespace-nowrap', $badge]) }}>
    <span class="status {{ $dot }}" aria-hidden="true"></span>{{ $status->label() }}
</span>
