@extends('layouts.admin', ['title' => 'Pièces de « '.$service->title_fr.' »', 'breadcrumbs' => [['label' => 'Fiches services', 'url' => route('admin.services.index')], ['label' => $service->code, 'url' => route('admin.services.show', $service)], ['label' => 'Pièces à fournir']]])

@php
    $fields = ['uuid', 'label_fr', 'label_en', 'is_mandatory'];
    // Après une erreur ou un refus : la saisie envoyée ; sinon les pièces enregistrées. Le verrou vient toujours de la base.
    $source = is_array(old('requirements')) ? array_values(old('requirements')) : $rows;
    $initial = collect($source)->values()->map(function ($row, int $index) use ($fields, $errors, $lockedKinds) {
        $row = is_array($row) ? $row : [];
        $kind = is_string($row['uuid'] ?? null) ? ($lockedKinds[strtolower($row['uuid'])] ?? null) : null;

        return [
            ...collect($fields)->mapWithKeys(fn (string $field) => [$field => $row[$field] ?? null])->all(),
            'is_mandatory' => $kind !== null || filter_var($row['is_mandatory'] ?? true, FILTER_VALIDATE_BOOL),
            'kind' => $kind,
            'errors' => collect($fields)->mapWithKeys(fn (string $field) => [$field => $errors->first('requirements.'.$index.'.'.$field)])->filter()->all(),
        ];
    })->all();
    $blank = ['uuid' => null, 'label_fr' => '', 'label_en' => '', 'is_mandatory' => true, 'kind' => null];
@endphp

@section('content')
    <x-admin.page-header eyebrow="Fiche service · {{ $service->code }}" title="Pièces à fournir"
        subtitle="Liste complète, affichée dans l’ordre d’ajout ; une nouvelle pièce s’ajoute à la fin. Une pièce retirée de la liste est supprimée à l’enregistrement.">
        <a class="btn btn-ghost" href="{{ route('admin.services.show', $service) }}#pieces">Retour à la fiche</a>
    </x-admin.page-header>

    <form method="post" action="{{ route('admin.services.requirements.update', $service) }}" class="flex max-w-5xl flex-col gap-4" data-once
        x-data="rowList(@js($initial), @js($blank))">
        @csrf
        @method('put')

        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <span class="font-medium">Les pièces n’ont pas été enregistrées : corrigez les champs signalés.{{ $errors->first('requirements') ? ' '.$errors->first('requirements') : '' }}</span>
            </div>
        @endif

        @if ($lockedKinds !== [])
            <div class="alert alert-info items-start" role="note">
                <x-admin.icon name="lock" class="size-5 shrink-0" />
                <p>Une pièce marquée « Contrôlée à la soumission » est vérifiée sur chaque demande : elle reste obligatoire et ne se retire pas ici. Seuls ses libellés se modifient.</p>
            </div>
        @endif

        <p x-show="rows.length === 0" x-cloak class="rounded-box border border-dashed border-base-300 p-4 text-base-content/70">Aucune pièce. La rubrique « Pièces à fournir » restera signalée « À fournir ».</p>

        <ol class="flex flex-col gap-4">
            <template x-for="(row, index) in rows" :key="row.key">
                <li class="card border border-base-300 bg-base-100" :data-row-key="row.key">
                    <div class="card-body gap-4">
                        <input type="hidden" :name="`requirements[${index}][uuid]`" :value="row.uuid ?? ''">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h2 class="flex flex-wrap items-center gap-2 text-lg font-semibold">
                                <span class="badge badge-primary tabular-nums" x-text="index + 1"></span>
                                <span x-text="row.uuid ? 'Pièce ' + (index + 1) : 'Nouvelle pièce'"></span>
                                <template x-if="row.kind">
                                    <span class="badge badge-info badge-outline gap-1 font-normal"><x-admin.icon name="lock" class="size-3.5" /><span x-text="'Contrôlée à la soumission : ' + row.kind"></span></span>
                                </template>
                            </h2>
                            <template x-if="! row.kind">
                                <button type="button" class="btn btn-ghost text-error" data-remove x-on:click="remove(index)" x-bind:aria-label="'Retirer la pièce ' + (index + 1)"><x-admin.icon name="trash" class="size-4" />Retirer</button>
                            </template>
                        </div>
                        <p class="text-sm text-error" x-show="row.errors.uuid" x-text="row.errors.uuid"></p>
                        <div class="grid gap-4 md:grid-cols-2">
                            @foreach (['fr' => 'français', 'en' => 'anglais'] as $locale => $language)
                                <div class="flex flex-col gap-1" lang="{{ $locale }}">
                                    <label class="font-medium" :for="`piece-${row.key}-label_{{ $locale }}`">Libellé ({{ $language }}{{ $locale === 'fr' ? ', obligatoire' : '' }})</label>
                                    <input type="text" class="input w-full" maxlength="255" :id="`piece-${row.key}-label_{{ $locale }}`" :name="`requirements[${index}][label_{{ $locale }}]`"
                                        x-model="row.label_{{ $locale }}" :class="row.errors.label_{{ $locale }} && 'input-error'" :aria-invalid="row.errors.label_{{ $locale }} ? 'true' : null"
                                        :aria-describedby="row.errors.label_{{ $locale }} ? `piece-${row.key}-label_{{ $locale }}-erreur` : null">
                                    <p class="text-sm text-error" :id="`piece-${row.key}-label_{{ $locale }}-erreur`" x-show="row.errors.label_{{ $locale }}" x-text="row.errors.label_{{ $locale }}"></p>
                                </div>
                            @endforeach
                        </div>
                        <template x-if="row.kind">
                            <p class="text-sm text-base-content/70">Pièce obligatoire, contrôlée à la soumission : ni retirée ni rendue facultative ici.</p>
                        </template>
                        <template x-if="! row.kind">
                            <div>
                                <input type="hidden" :name="`requirements[${index}][is_mandatory]`" :value="row.is_mandatory ? 1 : 0">
                                <label class="flex items-center gap-3 font-medium">
                                    <input type="checkbox" class="toggle toggle-primary" x-model="row.is_mandatory">Pièce obligatoire
                                </label>
                                <p class="text-sm text-error" x-show="row.errors.is_mandatory" x-text="row.errors.is_mandatory"></p>
                            </div>
                        </template>
                    </div>
                </li>
            </template>
        </ol>

        <p class="sr-only" aria-live="polite" x-text="announcement"></p>

        <div class="flex flex-wrap gap-3">
            <button type="button" class="btn btn-outline btn-primary" data-add x-on:click="add()" x-bind:disabled="rows.length >= 50"><x-admin.icon name="plus" class="size-4" />Ajouter une pièce</button>
            <button class="btn btn-accent font-bold">Enregistrer les pièces</button>
            <a class="btn btn-ghost" href="{{ route('admin.services.show', $service) }}#pieces">Annuler</a>
        </div>
    </form>
@endsection
