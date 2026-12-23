@php
    use App\Support\Admin\IndicatorSheet;
    $title = $indicator ? 'Modifier la valeur' : 'Nouvelle valeur';
@endphp
@extends('layouts.admin', ['title' => $title, 'breadcrumbs' => [
    ['label' => 'Observatoire', 'url' => route('admin.observatory.index')],
    ['label' => 'Indicateurs', 'url' => route('admin.observatory.indicators.index')],
    ['label' => $title],
]])

@section('content')
    <x-admin.page-header eyebrow="Observatoire · Indicateurs" :title="$title"
        subtitle="Une valeur par mode, clé et mois : une valeur existante se modifie. Aucune valeur n’est saisie à la place de l’OIC.">
        <a class="btn btn-ghost" href="{{ route('admin.observatory.indicators.index') }}">Retour aux indicateurs</a>
    </x-admin.page-header>

    <form method="post" action="{{ $indicator ? route('admin.observatory.indicators.update', $indicator) : route('admin.observatory.indicators.store') }}" class="flex max-w-4xl flex-col gap-6" data-once>
        @csrf
        @if ($indicator) @method('put') @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert"><span class="font-medium">La valeur n’a pas été enregistrée : corrigez les champs signalés.</span></div>
        @endif

        <x-admin.panel title="Indicateur">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.form-field name="mode" type="select" label="Mode" :value="$indicator?->mode" :options="$modes" placeholder="Choisir un mode" required />
                <x-admin.form-field name="key" label="Clé" :value="$indicator?->key" required maxlength="100" autocomplete="off" spellcheck="false"
                    hint="Identifiant stable de la série : lettres minuscules sans accent, chiffres et _ . -" />
            </div>
            <x-admin.translatable-field field="label" label="Libellé" :model="$indicator" required maxlength="255" />
        </x-admin.panel>

        <x-admin.panel title="Valeur">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-admin.form-field name="period" type="month" label="Période" :value="$indicator?->period" required hint="Mois (AAAA-MM)." />
                <x-admin.form-field name="value" type="text" inputmode="decimal" label="Valeur" :value="IndicatorSheet::input($indicator?->value)" required
                    hint="Nombre, 4 décimales au plus ; virgule ou point, espaces de milliers admis." />
                <x-admin.form-field name="unit" label="Unité" :value="$indicator?->unit" maxlength="30" hint="Facultative." />
            </div>
            <x-admin.form-field name="source" label="Source" :value="$indicator?->source" maxlength="255" hint="Facultative." />
        </x-admin.panel>

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent font-bold">{{ $indicator ? 'Enregistrer la valeur' : 'Ajouter la valeur' }}</button>
            <a class="btn btn-ghost" href="{{ route('admin.observatory.indicators.index') }}">Annuler</a>
        </div>
    </form>
@endsection
