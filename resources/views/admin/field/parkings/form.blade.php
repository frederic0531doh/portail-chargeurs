@php
    $title = $parking ? 'Modifier « '.$parking->name.' »' : 'Ajouter un parc';
@endphp
@extends('layouts.admin', ['title' => $title, 'breadcrumbs' => [['label' => 'Parcs de stationnement', 'url' => route('admin.parking.index')], ['label' => 'Parcs, entrées et sorties', 'url' => route('admin.parking.sites.index')], ['label' => $parking ? 'Modifier' : 'Ajouter']]])

@section('content')
    <x-admin.page-header eyebrow="Parcs de stationnement" :title="$title">
        <a class="btn btn-ghost" href="{{ $parking ? route('admin.parking.sites.show', $parking) : route('admin.parking.sites.index') }}">Retour</a>
    </x-admin.page-header>

    <form method="post" action="{{ $parking ? route('admin.parking.sites.update', $parking) : route('admin.parking.sites.store') }}" class="flex max-w-3xl flex-col gap-6" data-once>
        @csrf
        @if ($parking) @method('put') @endif
        <x-admin.panel title="Parc">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.form-field name="name" label="Nom" :value="$parking?->name" maxlength="255" required />
                <x-admin.form-field name="site" type="select" label="Zone" :value="$parking?->site" :options="$sites" placeholder="Choisir" required />
                <x-admin.form-field name="address" label="Adresse" :value="$parking?->address" maxlength="255" hint="Laissez vide tant qu’elle n’est pas fournie." />
                <x-admin.form-field name="opening_hours" label="Horaires" :value="$parking?->opening_hours" maxlength="255" hint="Vide : « [à fournir] » sur le portail." />
                <x-admin.form-field name="capacity" type="number" label="Capacité (places)" :value="$parking?->capacity" min="0" max="100000" step="1"
                    hint="Vide tant que l’OIC ne l’a pas fournie : aucune limite n’est alors appliquée aux entrées." />
                <div class="flex flex-col gap-1">
                    <span class="font-medium">Camions présents</span>
                    <p class="tabular-nums">{{ $parking?->occupied ?? 0 }}</p>
                    <p class="text-sm text-base-content/70">Ne se saisit pas : suit les entrées et les sorties.</p>
                </div>
                <x-admin.form-field name="lat" label="Latitude" :value="$parking?->lat" inputmode="decimal" hint="Facultative, en degrés décimaux." />
                <x-admin.form-field name="lng" label="Longitude" :value="$parking?->lng" inputmode="decimal" hint="Facultative, en degrés décimaux." />
            </div>
            <x-admin.form-field name="is_active" type="toggle" label="Ouvert aux réservations et aux entrées" :value="$parking?->is_active ?? true" />
        </x-admin.panel>
        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent font-bold">{{ $parking ? 'Enregistrer' : 'Ajouter le parc' }}</button>
            <a class="btn btn-ghost" href="{{ $parking ? route('admin.parking.sites.show', $parking) : route('admin.parking.sites.index') }}">Annuler</a>
        </div>
    </form>
@endsection
