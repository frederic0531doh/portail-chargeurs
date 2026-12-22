@php
    $title = $notice ? 'Modifier l’avis' : 'Nouvel avis';
    $local = fn ($value) => $value?->clone()->tz(config('portail.timezone'))->format('Y-m-d\TH:i');
    $missingEn = $notice ? collect(['title_en' => 'titre', 'body_en' => 'texte'])->filter(fn ($label, $field) => blank($notice->getAttribute($field)))->values()->all() : [];
@endphp
@extends('layouts.admin', ['title' => $title, 'breadcrumbs' => array_values(array_filter([
    ['label' => 'Avis et informations', 'url' => route('admin.notices.index')],
    $notice ? ['label' => $notice->title_fr, 'url' => route('admin.notices.show', $notice)] : null,
    ['label' => $notice ? 'Modifier' : 'Nouvel avis'],
]))])

@section('content')
    <x-admin.page-header eyebrow="Avis et informations" :title="$title"
        subtitle="Texte brut, saisi tel que fourni par l’OIC : les retours à la ligne sont conservés, sans mise en forme. Un texte anglais laissé vide reste signalé « À fournir ».">
        <a class="btn btn-ghost" href="{{ $notice ? route('admin.notices.show', $notice) : route('admin.notices.index') }}">{{ $notice ? 'Retour à l’avis' : 'Retour aux avis' }}</a>
    </x-admin.page-header>

    <form method="post" action="{{ $notice ? route('admin.notices.update', $notice) : route('admin.notices.store') }}" class="flex max-w-4xl flex-col gap-6" data-once>
        @csrf
        @if ($notice) @method('put') @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert"><span class="font-medium">L’avis n’a pas été enregistré : corrigez les champs signalés (onglets Français et Anglais).</span></div>
        @endif

        @if ($notice?->is_published)
            <div class="alert alert-info" role="note">
                <span>Avis publié : les modifications paraissent aussitôt sur le portail et dans l’application.@if ($notice->push_sent_at) La notification push déjà envoyée n’est pas renvoyée.@endif</span>
            </div>
        @elseif (! $notice)
            <p class="text-sm text-base-content/70">L’avis est créé non publié. Vous le publierez, puis l’enverrez éventuellement en notification push, depuis sa fiche.</p>
        @endif

        <x-admin.panel title="Avis">
            <div class="max-w-sm">
                <x-admin.form-field name="kind" type="select" label="Type" :value="$notice?->kind" :options="$kinds" placeholder="Choisir un type" required />
            </div>
            <x-admin.translatable-field field="title" label="Titre" :model="$notice" required maxlength="255" />
            <x-admin.translatable-field field="body" label="Texte" :model="$notice" type="textarea" required maxlength="10000" rows="8" />
            @if ($missingEn !== [])
                <p class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="badge badge-warning badge-outline badge-sm">À fournir</span>
                    <span>Anglais : {{ implode(' et ', $missingEn) }}</span>
                </p>
            @endif
        </x-admin.panel>

        <x-admin.panel title="Période de validité">
            <p class="text-sm text-base-content/70">Heure d’Abidjan. Sans début, l’avis paraît dès sa publication ; sans fin, il reste affiché jusqu’à son retrait. Un avis échu ne se publie plus.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.form-field name="starts_at" type="datetime-local" label="Début de validité" :value="$local($notice?->starts_at)"
                    hint="Facultatif. Date affichée sur le portail quand elle est saisie." />
                <x-admin.form-field name="ends_at" type="datetime-local" label="Fin de validité" :value="$local($notice?->ends_at)"
                    hint="Facultative. Postérieure au début." />
            </div>
        </x-admin.panel>

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent font-bold">{{ $notice ? 'Enregistrer l’avis' : 'Créer l’avis' }}</button>
            <a class="btn btn-ghost" href="{{ $notice ? route('admin.notices.show', $notice) : route('admin.notices.index') }}">Annuler</a>
        </div>
    </form>
@endsection
