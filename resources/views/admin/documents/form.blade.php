@php
    use App\Support\Admin\DocumentSheet;
    use App\Support\Admin\UploadLimit;

    $title = $document ? 'Modifier le document' : 'Nouveau document';
    $tooLarge = UploadLimit::isTooLargeReturn(request());
@endphp
@extends('layouts.admin', ['title' => $title, 'breadcrumbs' => array_values(array_filter([
    ['label' => 'Documents', 'url' => route('admin.documents.index')],
    $document ? ['label' => $document->title_fr, 'url' => route('admin.documents.show', $document)] : null,
    ['label' => $document ? 'Modifier' : 'Nouveau document'],
]))])

@section('content')
    <x-admin.page-header eyebrow="Documents" :title="$title"
        subtitle="Titre saisi tel que fourni par l’OIC. Un titre anglais laissé vide reste signalé « À fournir ».">
        <a class="btn btn-ghost" href="{{ $document ? route('admin.documents.show', $document) : route('admin.documents.index') }}">{{ $document ? 'Retour au document' : 'Retour aux documents' }}</a>
    </x-admin.page-header>

    <form method="post" action="{{ $document ? route('admin.documents.update', $document) : route('admin.documents.store') }}"
        @unless ($document) enctype="multipart/form-data" @endunless class="flex max-w-4xl flex-col gap-6" data-once>
        @csrf
        @if ($document) @method('put') @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert"><span class="font-medium">Le document n’a pas été enregistré : corrigez les champs signalés (onglets Français et Anglais).</span></div>
        @endif

        @if ($document?->is_published)
            <div class="alert alert-info" role="note"><span>Document publié : les modifications paraissent aussitôt sur le portail et dans l’application.</span></div>
        @elseif (! $document)
            <p class="text-sm text-base-content/70">Le document est déposé non publié. Vous le publierez depuis sa fiche.</p>
        @endif

        <x-admin.panel title="Document">
            <x-admin.translatable-field field="title" label="Titre" :model="$document" required maxlength="255" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.form-field name="kind" type="select" label="Type" :value="$document?->kind" :options="$kinds" placeholder="Choisir un type" required />
                <x-admin.form-field name="service" type="select" label="Fiche service" :value="$document?->service?->slug" :options="$serviceOptions" placeholder="Aucune fiche"
                    :hint="$document?->service_id ? 'Pour rattacher le document à une autre fiche, choisissez d’abord « Aucune fiche » et enregistrez, puis choisissez la nouvelle fiche.' : 'Facultative : le document est alors proposé sur cette fiche.'" />
            </div>
        </x-admin.panel>

        @unless ($document)
            <x-admin.panel title="Fichier">
                <x-admin.file-upload name="file" label="Fichier" :accept="DocumentSheet::accept()" :hint="DocumentSheet::fileHint()" required
                    :max-bytes="UploadLimit::effectiveBytes((int) config('portail.documents.max_kb'))"
                    :error="$tooLarge && ! $errors->has('file') ? UploadLimit::tooLargeMessage() : null" />
            </x-admin.panel>
        @endunless

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent font-bold">{{ $document ? 'Enregistrer le document' : 'Déposer le document' }}</button>
            <a class="btn btn-ghost" href="{{ $document ? route('admin.documents.show', $document) : route('admin.documents.index') }}">Annuler</a>
        </div>
    </form>
@endsection
