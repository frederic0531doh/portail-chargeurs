@php
    $title = $faq ? 'Modifier une question' : 'Ajouter une question';
@endphp
@extends('layouts.admin', ['title' => $title.' · '.$service->code, 'breadcrumbs' => [['label' => 'Fiches services', 'url' => route('admin.services.index')], ['label' => $service->code, 'url' => route('admin.services.show', $service)], ['label' => $faq ? 'Modifier une question' : 'Nouvelle question']]])

@section('content')
    <x-admin.page-header eyebrow="Questions fréquentes · {{ $service->title_fr }}" :title="$title"
        subtitle="Question et réponse saisies telles que fournies par l’OIC. Une question ne se publie que complète en français, sans passage entre crochets.">
        <a class="btn btn-ghost" href="{{ route('admin.services.show', $service) }}#questions">Retour à la fiche</a>
    </x-admin.page-header>

    <form method="post" action="{{ $faq ? route('admin.services.faqs.update', [$service, $faq]) : route('admin.services.faqs.store', $service) }}" class="flex max-w-4xl flex-col gap-6" data-once>
        @csrf
        @if ($faq) @method('put') @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert"><span class="font-medium">La question n’a pas été enregistrée : corrigez les champs signalés (onglets Français et Anglais).</span></div>
        @endif

        <x-admin.panel title="Question">
            @if ($faq)
                <p class="text-sm">
                    @if ($faq->is_published)
                        <span class="badge badge-success badge-sm">Publiée</span> Les changements paraissent aussitôt sur le portail et dans l’application.
                    @else
                        <span class="badge badge-ghost badge-sm">Masquée</span> Publiez-la depuis la fiche une fois enregistrée.
                    @endif
                </p>
            @else
                <p class="text-sm text-base-content/70">La nouvelle question est masquée et se place à la fin des questions de la fiche.</p>
            @endif
            <x-admin.translatable-field field="question" label="Question" :model="$faq" required maxlength="255" />
            <x-admin.translatable-field field="answer" label="Réponse" :model="$faq" type="textarea" required maxlength="10000" rows="6" />
        </x-admin.panel>

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent font-bold">{{ $faq ? 'Enregistrer la question' : 'Ajouter la question' }}</button>
            <a class="btn btn-ghost" href="{{ route('admin.services.show', $service) }}#questions">Annuler</a>
        </div>
    </form>
@endsection
