@extends('layouts.admin', ['title' => 'Étapes de « '.$service->title_fr.' »', 'breadcrumbs' => [['label' => 'Fiches services', 'url' => route('admin.services.index')], ['label' => $service->code, 'url' => route('admin.services.show', $service)], ['label' => 'Étapes']]])

@php
    $fields = ['uuid', 'title_fr', 'title_en', 'text_fr', 'text_en', 'requires_account'];
    // Après une erreur : la saisie envoyée, avec le message de chaque champ ; sinon les étapes enregistrées.
    $source = is_array(old('steps')) ? array_values(old('steps')) : $rows;
    $initial = collect($source)->values()->map(fn ($row, int $index) => [
        ...collect($fields)->mapWithKeys(fn (string $field) => [$field => is_array($row) ? ($row[$field] ?? null) : null])->all(),
        'requires_account' => filter_var(is_array($row) ? ($row['requires_account'] ?? false) : false, FILTER_VALIDATE_BOOL),
        'errors' => collect($fields)->mapWithKeys(fn (string $field) => [$field => $errors->first('steps.'.$index.'.'.$field)])->filter()->all(),
    ])->all();
    $blank = ['uuid' => null, 'title_fr' => '', 'title_en' => '', 'text_fr' => '', 'text_en' => '', 'requires_account' => false];
@endphp

@section('content')
    <x-admin.page-header eyebrow="Fiche service · {{ $service->code }}" title="Étapes « Comment l’obtenir »"
        subtitle="Liste complète, dans l’ordre du portail. Une étape retirée de la liste est supprimée à l’enregistrement.">
        <a class="btn btn-ghost" href="{{ route('admin.services.show', $service) }}#etapes">Retour à la fiche</a>
    </x-admin.page-header>

    <form method="post" action="{{ route('admin.services.steps.update', $service) }}" class="flex max-w-5xl flex-col gap-4" data-once
        x-data="rowList(@js($initial), @js($blank))">
        @csrf
        @method('put')

        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <span class="font-medium">Les étapes n’ont pas été enregistrées : corrigez les champs signalés.{{ $errors->first('steps') ? ' '.$errors->first('steps') : '' }}</span>
            </div>
        @endif

        <p x-show="rows.length === 0" x-cloak class="rounded-box border border-dashed border-base-300 p-4 text-base-content/70">Aucune étape. La rubrique « Comment l’obtenir » restera signalée « À fournir ».</p>

        <ol class="flex flex-col gap-4">
            <template x-for="(row, index) in rows" :key="row.key">
                <li class="card border border-base-300 bg-base-100" :data-row-key="row.key">
                    <div class="card-body gap-4">
                        <input type="hidden" :name="`steps[${index}][uuid]`" :value="row.uuid ?? ''">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h2 class="flex items-center gap-2 text-lg font-semibold">
                                <span class="badge badge-primary tabular-nums" x-text="index + 1"></span>
                                <span x-text="row.uuid ? 'Étape ' + (index + 1) : 'Nouvelle étape'"></span>
                            </h2>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="join">
                                    <button type="button" class="btn btn-square join-item" data-move="up" x-bind:disabled="index === 0" x-on:click="move(index, -1)" x-bind:aria-label="'Monter l’étape ' + (index + 1)"><x-admin.icon name="sort-asc" /></button>
                                    <button type="button" class="btn btn-square join-item" data-move="down" x-bind:disabled="index === rows.length - 1" x-on:click="move(index, 1)" x-bind:aria-label="'Descendre l’étape ' + (index + 1)"><x-admin.icon name="sort-desc" /></button>
                                </span>
                                <button type="button" class="btn btn-ghost text-error" data-remove x-on:click="remove(index)" x-bind:aria-label="'Retirer l’étape ' + (index + 1)"><x-admin.icon name="trash" class="size-4" />Retirer</button>
                            </div>
                        </div>
                        <p class="text-sm text-error" x-show="row.errors.uuid" x-text="row.errors.uuid"></p>
                        <div class="grid gap-4 md:grid-cols-2">
                            @foreach (['fr' => 'français', 'en' => 'anglais'] as $locale => $language)
                                <div class="flex flex-col gap-3" lang="{{ $locale }}">
                                    <div class="flex flex-col gap-1">
                                        <label class="font-medium" :for="`etape-${row.key}-title_{{ $locale }}`">Titre ({{ $language }}{{ $locale === 'fr' ? ', obligatoire' : '' }})</label>
                                        <input type="text" class="input w-full" maxlength="255" :id="`etape-${row.key}-title_{{ $locale }}`" :name="`steps[${index}][title_{{ $locale }}]`"
                                            x-model="row.title_{{ $locale }}" :class="row.errors.title_{{ $locale }} && 'input-error'" :aria-invalid="row.errors.title_{{ $locale }} ? 'true' : null"
                                            :aria-describedby="row.errors.title_{{ $locale }} ? `etape-${row.key}-title_{{ $locale }}-erreur` : null">
                                        <p class="text-sm text-error" :id="`etape-${row.key}-title_{{ $locale }}-erreur`" x-show="row.errors.title_{{ $locale }}" x-text="row.errors.title_{{ $locale }}"></p>
                                    </div>
                                    <div class="flex flex-col gap-1">
                                        <label class="font-medium" :for="`etape-${row.key}-text_{{ $locale }}`">Précisions ({{ $language }}, facultatives)</label>
                                        <textarea rows="3" class="textarea w-full" maxlength="5000" :id="`etape-${row.key}-text_{{ $locale }}`" :name="`steps[${index}][text_{{ $locale }}]`"
                                            x-model="row.text_{{ $locale }}" :class="row.errors.text_{{ $locale }} && 'textarea-error'" :aria-invalid="row.errors.text_{{ $locale }} ? 'true' : null"></textarea>
                                        <p class="text-sm text-error" x-show="row.errors.text_{{ $locale }}" x-text="row.errors.text_{{ $locale }}"></p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <input type="hidden" :name="`steps[${index}][requires_account]`" :value="row.requires_account ? 1 : 0">
                        <label class="flex items-center gap-3 font-medium">
                            <input type="checkbox" class="toggle toggle-primary" x-model="row.requires_account">Étape réservée aux chargeurs connectés (compte requis)
                        </label>
                    </div>
                </li>
            </template>
        </ol>

        <p class="sr-only" aria-live="polite" x-text="announcement"></p>

        <div class="flex flex-wrap gap-3">
            <button type="button" class="btn btn-outline btn-primary" data-add x-on:click="add()" x-bind:disabled="rows.length >= 50"><x-admin.icon name="plus" class="size-4" />Ajouter une étape</button>
            <button class="btn btn-accent font-bold">Enregistrer les étapes</button>
            <a class="btn btn-ghost" href="{{ route('admin.services.show', $service) }}#etapes">Annuler</a>
        </div>
    </form>
@endsection
