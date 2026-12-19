{{--
    Fiche dossier en deux colonnes : slot par défaut à gauche (données, pièces, historique), slot `aside` à droite
    (panneau d'actions, assignation, notes). `next` : adresse du dossier suivant de la file.
--}}
@props(['title', 'eyebrow' => null, 'status' => null, 'since' => null, 'target' => null, 'back' => null, 'backLabel' => 'Retour à la file', 'asideLabel' => 'Instruction du dossier', 'next' => null])
<div {{ $attributes->class(['flex flex-col gap-6']) }}>
    <x-admin.page-header :title="$title" :eyebrow="$eyebrow">
        @if ($back)
            <a class="btn btn-ghost" href="{{ $back }}">{{ $backLabel }}</a>
        @endif
        @if ($next)
            <a class="btn btn-outline btn-primary" href="{{ $next }}">Dossier suivant<x-admin.icon name="chevron-right" class="size-4" /></a>
        @endif
    </x-admin.page-header>
    @if ($status || $since)
        <p class="flex flex-wrap items-center gap-3">
            @if ($status)<x-admin.status-badge :status="$status" />@endif
            @if ($since)<span class="text-sm">Ancienneté : <x-admin.age-badge :since="$since" :target="$target" /></span>@endif
        </p>
    @endif
    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="flex min-w-0 flex-col gap-6">{{ $slot }}</div>
        @isset($aside)
            <aside class="flex flex-col gap-6 lg:sticky lg:top-20" aria-label="{{ $asideLabel }}">{{ $aside }}</aside>
        @endisset
    </div>
</div>
