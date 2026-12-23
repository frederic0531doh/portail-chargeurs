@php
    use App\Support\Admin\UploadLimit;

    $title = $publication ? 'Modifier la publication' : 'Nouvelle publication';
    $tooLarge = UploadLimit::isTooLargeReturn(request());
    $maxKb = (int) config('portail.observatory.max_kb');
    $public = old('is_public', $publication ? (int) $publication->is_public : 0);
@endphp
@extends('layouts.admin', ['title' => $title, 'breadcrumbs' => array_values(array_filter([
    ['label' => 'Observatoire', 'url' => route('admin.observatory.index')],
    $publication ? ['label' => $publication->title_fr, 'url' => route('admin.observatory.publications.show', $publication)] : null,
    ['label' => $publication ? 'Modifier' : 'Nouvelle publication'],
]))])

@section('content')
    <x-admin.page-header eyebrow="Observatoire" :title="$title"
        subtitle="Textes saisis tels que fournis par l’OIC. Un texte anglais laissé vide reste signalé « À fournir ».">
        <a class="btn btn-ghost" href="{{ $publication ? route('admin.observatory.publications.show', $publication) : route('admin.observatory.index') }}">{{ $publication ? 'Retour à la publication' : 'Retour aux publications' }}</a>
    </x-admin.page-header>

    <form method="post" action="{{ $publication ? route('admin.observatory.publications.update', $publication) : route('admin.observatory.publications.store') }}"
        @unless ($publication) enctype="multipart/form-data" @endunless class="flex max-w-4xl flex-col gap-6" data-once>
        @csrf
        @if ($publication) @method('put') @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert"><span class="font-medium">La publication n’a pas été enregistrée : corrigez les champs signalés (onglets Français et Anglais).</span></div>
        @endif

        @if ($publication?->is_published)
            <div class="alert alert-info" role="note"><span>Publication publiée : les modifications paraissent aussitôt sur le portail et dans l’application.</span></div>
        @elseif (! $publication)
            <p class="text-sm text-base-content/70">La publication est déposée non publiée. Vous la publierez depuis sa fiche.</p>
        @endif

        <x-admin.panel title="Publication">
            <x-admin.form-field name="kind" type="select" label="Type" :value="$publication?->kind" :options="$kinds" placeholder="Choisir un type" required />
            <x-admin.translatable-field field="title" label="Titre" :model="$publication" required maxlength="255" />
            <x-admin.translatable-field field="summary" label="Résumé" :model="$publication" type="textarea" maxlength="5000" />
            <x-admin.form-field name="published_at" type="date" label="Date de publication" :value="$publication?->published_at?->clone()->tz(config('portail.timezone'))->format('Y-m-d')"
                hint="Date affichée. Vide : la date du jour de la publication. Une date future fait paraître la publication à cette date." />
        </x-admin.panel>

        <x-admin.panel title="Visibilité">
            <fieldset class="flex flex-col gap-3" @if ($errors->has('is_public')) aria-describedby="visibilite-erreur" @endif>
                <legend class="sr-only">Qui peut lire la publication</legend>
                <label class="flex cursor-pointer items-start gap-3">
                    <input type="radio" name="is_public" value="0" class="radio radio-primary mt-1" @checked((string) $public === '0')>
                    <span><span class="font-medium">Réservée aux chargeurs</span><span class="block text-sm text-base-content/70">Chargeurs connectés, membres d’une structure.</span></span>
                </label>
                <label class="flex cursor-pointer items-start gap-3">
                    <input type="radio" name="is_public" value="1" class="radio radio-primary mt-1" @checked((string) $public === '1')>
                    <span><span class="font-medium">Visible par les visiteurs</span><span class="block text-sm text-base-content/70">Tout le monde, sans compte.</span></span>
                </label>
                @error('is_public')<p id="visibilite-erreur" class="text-sm text-error">{{ $message }}</p>@enderror
            </fieldset>
        </x-admin.panel>

        @unless ($publication)
            <x-admin.panel title="Fichier">
                <x-admin.file-upload name="file" label="Fichier PDF" accept=".pdf,application/pdf" required
                    :hint="'PDF, '.UploadLimit::label(UploadLimit::effectiveBytes($maxKb)).' au plus.'.(UploadLimit::serverIsStricter($maxKb) ? ' Le serveur limite aujourd’hui l’envoi à '.UploadLimit::label((int) UploadLimit::serverBytes()).' ; '.UploadLimit::label($maxKb * 1024).' sont prévus.' : '')"
                    :max-bytes="UploadLimit::effectiveBytes($maxKb)"
                    :error="$tooLarge && ! $errors->has('file') ? UploadLimit::tooLargeMessage() : null" />
            </x-admin.panel>
        @endunless

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent font-bold">{{ $publication ? 'Enregistrer la publication' : 'Déposer la publication' }}</button>
            <a class="btn btn-ghost" href="{{ $publication ? route('admin.observatory.publications.show', $publication) : route('admin.observatory.index') }}">Annuler</a>
        </div>
    </form>
@endsection
