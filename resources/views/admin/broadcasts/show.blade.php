@php
    use App\Support\Admin\BroadcastState;
    use App\Support\DisplayDate;

    $date = fn ($value) => DisplayDate::format($value, 'DD/MM/YYYY HH:mm');
    $number = fn (int $value) => number_format($value, 0, ',', "\u{202F}");
@endphp

@extends('layouts.admin', ['title' => $broadcast->title_fr, 'breadcrumbs' => [['label' => 'Notifications', 'url' => route('admin.notifications.index')], ['label' => $broadcast->title_fr]]])

@section('content')
    <x-admin.record-layout eyebrow="Envoi ciblé" :title="$broadcast->title_fr" :status="BroadcastState::of($broadcast)"
        :back="route('admin.notifications.index')" back-label="Retour aux notifications" aside-label="Envoi">

        <x-admin.panel title="Message">
            <div class="grid gap-6 md:grid-cols-2">
                @foreach (['fr' => 'Français', 'en' => 'Anglais'] as $locale => $language)
                    <div class="flex min-w-0 flex-col gap-2" lang="{{ $locale }}">
                        <p class="text-sm text-base-content/70">{{ $language }}</p>
                        @if (filled($broadcast->getAttribute('title_'.$locale)))
                            <p class="text-lg font-semibold break-words">{{ $broadcast->getAttribute('title_'.$locale) }}</p>
                            <p class="break-words whitespace-pre-line">{{ $broadcast->getAttribute('body_'.$locale) ?? $broadcast->body_fr }}</p>
                        @else
                            <p class="text-base-content/70">Non fourni : le texte français a été envoyé.</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.panel title="Envoi">
                <dl class="grid gap-3">
                    <div><dt class="text-sm text-base-content/70">Expéditeur</dt><dd>{{ $broadcast->sender?->name ?? 'Compte supprimé' }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Envoyé le</dt><dd class="tabular-nums">{{ $date($broadcast->created_at) }}</dd></div>
                    <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Destinataires</dt><dd>{{ BroadcastState::target($broadcast) }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Canaux</dt><dd>{{ $broadcast->channels->map->label()->join(', ') }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Nombre de chargeurs</dt><dd class="tabular-nums">{{ $number((int) $broadcast->recipients) }}</dd></div>
                    @if ($broadcast->sendsPush())
                        <div><dt class="text-sm text-base-content/70">Appareils mobiles</dt><dd class="tabular-nums">{{ $number((int) $broadcast->devices) }}</dd></div>
                    @endif
                    <div><dt class="text-sm text-base-content/70">État</dt>
                        <dd><x-admin.status-badge :status="BroadcastState::of($broadcast)" />
                            @if ($broadcast->completed_at)<span class="block text-sm tabular-nums">Terminé le {{ $date($broadcast->completed_at) }}</span>@endif
                        </dd>
                    </div>
                </dl>
                <p class="text-sm text-base-content/70">Aucune adresse n’est conservée. Un envoi ne s’annule pas ; pour corriger, faites un nouvel envoi.</p>
            </x-admin.panel>
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
