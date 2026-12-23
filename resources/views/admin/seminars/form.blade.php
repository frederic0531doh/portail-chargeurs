@php
    $title = $session ? 'Modifier la session' : 'Nouvelle session';
    $local = fn ($value) => $value?->clone()->tz(config('portail.timezone'))->format('Y-m-d\TH:i');
@endphp
@extends('layouts.admin', ['title' => $title, 'breadcrumbs' => array_values(array_filter([
    ['label' => 'Séminaires', 'url' => route('admin.seminars.index')],
    $session ? ['label' => $session->title_fr, 'url' => route('admin.seminars.show', $session)] : null,
    ['label' => $session ? 'Modifier' : 'Nouvelle session'],
]))])

@section('content')
    <x-admin.page-header eyebrow="Séminaires" :title="$title"
        subtitle="Textes saisis tels que fournis par l’OIC. Un texte anglais laissé vide reste signalé « À fournir ».">
        <a class="btn btn-ghost" href="{{ $session ? route('admin.seminars.show', $session) : route('admin.seminars.index') }}">{{ $session ? 'Retour à la session' : 'Retour aux sessions' }}</a>
    </x-admin.page-header>

    <form method="post" action="{{ $session ? route('admin.seminars.update', $session) : route('admin.seminars.store') }}" class="flex max-w-4xl flex-col gap-6" data-once>
        @csrf
        @if ($session) @method('put') @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert"><span class="font-medium">La session n’a pas été enregistrée : corrigez les champs signalés (onglets Français et Anglais).</span></div>
        @endif

        @if ($session?->is_published)
            <div class="alert alert-info" role="note"><span>Session publiée : les modifications paraissent aussitôt au calendrier. Un tarif changé ne modifie pas les inscriptions déjà faites.</span></div>
        @elseif (! $session)
            <p class="text-sm text-base-content/70">La session est créée non publiée. Vous la publierez depuis sa fiche.</p>
        @endif

        <x-admin.panel title="Session">
            <x-admin.form-field name="kind" type="select" label="Type" :value="$session?->kind" :options="$kinds" placeholder="Choisir un type" required />
            <x-admin.translatable-field field="title" label="Titre" :model="$session" required maxlength="255" />
            <x-admin.translatable-field field="description" label="Description" :model="$session" type="textarea" maxlength="10000" />
        </x-admin.panel>

        <x-admin.panel title="Lieu et dates">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.form-field name="city" label="Ville" :value="$session?->city" required maxlength="100" />
                <x-admin.form-field name="venue" label="Lieu" :value="$session?->venue" maxlength="255" hint="Facultatif : salle, adresse." />
                <x-admin.form-field name="starts_at" type="datetime-local" label="Début" :value="$local($session?->starts_at)" required hint="Heure d’Abidjan." />
                <x-admin.form-field name="ends_at" type="datetime-local" label="Fin" :value="$local($session?->ends_at)" hint="Facultative, après le début. Heure d’Abidjan." />
            </div>
        </x-admin.panel>

        <x-admin.panel title="Places et tarif">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.form-field name="capacity" type="text" inputmode="numeric" label="Capacité" :value="$session?->capacity" maxlength="6"
                    hint="Facultative : laissée vide, les places ne sont pas comptées. Elle ne descend pas sous le nombre d’inscrits." />
                <x-admin.form-field name="fee_xof" type="text" inputmode="numeric" label="Tarif (FCFA)" :value="$session?->fee_xof" maxlength="12"
                    hint="Facultatif : laissé vide, il reste « [à fournir] » et rien n’est payé en ligne (vous confirmez chaque inscription). Connu, il est payé en ligne et le paiement confirme l’inscription." />
            </div>
        </x-admin.panel>

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent font-bold">{{ $session ? 'Enregistrer la session' : 'Créer la session' }}</button>
            <a class="btn btn-ghost" href="{{ $session ? route('admin.seminars.show', $session) : route('admin.seminars.index') }}">Annuler</a>
        </div>
    </form>
@endsection
