@extends('layouts.admin', ['title' => $service->title_fr, 'breadcrumbs' => [['label' => 'Fiches services', 'url' => route('admin.services.index')], ['label' => $service->code]]])

@php
    use App\Support\Admin\ServiceSheet;

    $published = fn (bool $isPublished) => $isPublished
        ? '<span class="badge badge-success badge-sm whitespace-nowrap">Publiée</span>'
        : '<span class="badge badge-ghost badge-sm whitespace-nowrap">Masquée</span>';
    $pendingFr = ServiceSheet::pending($service, 'fr');
    $pendingEn = ServiceSheet::pending($service, 'en');
    $portalUrl = $service->is_published ? route('services.show', $service) : null;
    $canUpdate = auth()->user()->can('update', $service);
    $canPublish = auth()->user()->can('publish', $service);
    $canReorder = auth()->user()->can('reorder', App\Models\Service::class);
@endphp

@section('content')
    <x-admin.record-layout eyebrow="Fiche service · {{ $service->code }}" :title="$service->title_fr" :back="route('admin.services.index')"
        back-label="Retour aux fiches" aside-label="Publication de la fiche" :next="$next ? route('admin.services.show', $next) : null">

        <x-admin.panel id="presentation">
            @include('admin.services.partials.panel-heading', ['heading' => 'Présentation', 'link' => $canUpdate ? route('admin.services.edit', $service) : null, 'linkLabel' => 'Modifier les textes'])
            <div class="overflow-x-auto">
                <table class="table">
                    <caption class="sr-only">Textes de la fiche en français et en anglais</caption>
                    <thead>
                        <tr><th scope="col" class="w-40">Rubrique</th><th scope="col">Français</th><th scope="col">Anglais</th></tr>
                    </thead>
                    <tbody>
                        @foreach (ServiceSheet::TEXTS as $field => $label)
                            <tr class="align-top">
                                <th scope="row">{{ $label }}</th>
                                @foreach (['fr', 'en'] as $locale)
                                    <td class="min-w-56" lang="{{ $locale }}">@include('admin.services.partials.text', ['text' => $service->getAttribute($field.'_'.$locale)])</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-admin.panel>

        <x-admin.panel id="etapes">
            @include('admin.services.partials.panel-heading', ['heading' => 'Comment l’obtenir', 'link' => $canUpdate ? route('admin.services.steps.edit', $service) : null, 'linkLabel' => 'Modifier les étapes'])
            @if ($service->steps->isEmpty())
                <p class="text-base-content/70">Aucune étape enregistrée.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($service->steps as $step)
                        <li class="grid gap-3 py-3 first:pt-0 last:pb-0 sm:grid-cols-[2.5rem_minmax(0,1fr)_minmax(0,1fr)]">
                            <span class="badge badge-primary badge-outline tabular-nums" aria-label="Étape {{ $step->position }}">{{ $step->position }}</span>
                            @foreach (['fr' => 'Français', 'en' => 'Anglais'] as $locale => $language)
                                <div class="min-w-0 break-words" lang="{{ $locale }}">
                                    <p class="text-sm text-base-content/70">{{ $language }}</p>
                                    <p class="font-semibold">@include('admin.services.partials.text', ['text' => $step->getAttribute('title_'.$locale)])</p>
                                    @if (filled($step->getAttribute('text_'.$locale)))
                                        <p class="whitespace-pre-line">{{ $step->getAttribute('text_'.$locale) }}</p>
                                    @endif
                                </div>
                            @endforeach
                            @if ($step->requires_account)
                                <p class="sm:col-start-2"><span class="badge badge-sm">Compte requis</span></p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-admin.panel id="pieces">
            @include('admin.services.partials.panel-heading', ['heading' => 'Pièces à fournir', 'link' => $canUpdate ? route('admin.services.requirements.edit', $service) : null, 'linkLabel' => 'Modifier les pièces'])
            @if ($service->requirements->isEmpty())
                <p class="text-base-content/70">Aucune pièce enregistrée.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table table-zebra">
                        <caption class="sr-only">Pièces à fournir</caption>
                        <thead>
                            <tr><th scope="col">Français</th><th scope="col">Anglais</th><th scope="col">Obligatoire</th><th scope="col">Contrôlée à la soumission</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($service->requirements as $requirement)
                                <tr class="align-top">
                                    <td class="min-w-48" lang="fr">@include('admin.services.partials.text', ['text' => $requirement->label_fr])</td>
                                    <td class="min-w-48" lang="en">@include('admin.services.partials.text', ['text' => $requirement->label_en])</td>
                                    <td>{{ $requirement->is_mandatory ? 'Oui' : 'Non' }}</td>
                                    <td>{{ ServiceSheet::documentKindLabel($requirement) ?? 'Non' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.panel>

        <x-admin.panel id="questions">
            @include('admin.services.partials.panel-heading', ['heading' => 'Questions fréquentes', 'link' => $canUpdate ? route('admin.services.faqs.create', $service) : null, 'linkLabel' => 'Ajouter une question', 'linkIcon' => 'plus'])
            @if ($service->faqs->isEmpty())
                <p class="text-base-content/70">Aucune question enregistrée.</p>
            @else
                <p class="text-sm text-base-content/70">Sur le portail, une question publiée n’apparaît que si la question et la réponse sont complètes. Elle ne se publie que complète en français, sans passage entre crochets.</p>
                <ol class="divide-y divide-base-300">
                    @foreach ($service->faqs as $faq)
                        <li class="flex flex-col gap-2 py-3 first:pt-0 last:pb-0">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="badge badge-primary badge-outline badge-sm tabular-nums" aria-label="Question {{ $loop->iteration }}">{{ $loop->iteration }}</span>
                                {!! $published($faq->is_published) !!}
                                @unless ($faq->isAnswered())
                                    <span class="badge badge-warning badge-outline badge-sm">Incomplète : non affichée</span>
                                @endunless
                            </p>
                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach (['fr' => 'Français', 'en' => 'Anglais'] as $locale => $language)
                                    <div class="min-w-0 break-words" lang="{{ $locale }}">
                                        <p class="text-sm text-base-content/70">{{ $language }}</p>
                                        <p class="font-semibold">@include('admin.services.partials.text', ['text' => $faq->getAttribute('question_'.$locale)])</p>
                                        <div>@include('admin.services.partials.text', ['text' => $faq->getAttribute('answer_'.$locale)])</div>
                                    </div>
                                @endforeach
                            </div>
                            @if ($canUpdate || $canPublish)
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($canUpdate)
                                        <a class="btn btn-sm btn-outline btn-primary" href="{{ route('admin.services.faqs.edit', [$service, $faq]) }}"><x-admin.icon name="pencil" class="size-4" />Modifier<span class="sr-only"> la question {{ $loop->iteration }}</span></a>
                                    @endif
                                    @if ($canPublish)
                                        @if ($faq->is_published)
                                            <form method="post" action="{{ route('admin.services.faqs.unpublish', [$service, $faq]) }}" data-once>
                                                @csrf
                                                <button class="btn btn-sm btn-outline">Masquer<span class="sr-only"> la question {{ $loop->iteration }}</span></button>
                                            </form>
                                        @else
                                            @php($answered = $faq->isAnswered('fr'))
                                            <form method="post" action="{{ route('admin.services.faqs.publish', [$service, $faq]) }}" data-once>
                                                @csrf
                                                <button class="btn btn-sm btn-success" @disabled(! $answered) @unless ($answered) aria-describedby="question-{{ $faq->uuid }}-incomplete" @endunless>Publier<span class="sr-only"> la question {{ $loop->iteration }}</span></button>
                                            </form>
                                            @unless ($answered)
                                                <span id="question-{{ $faq->uuid }}-incomplete" class="text-sm text-base-content/70">Publication impossible : question ou réponse française à compléter.</span>
                                            @endunless
                                        @endif
                                    @endif
                                    @if ($canUpdate)
                                        <button type="button" class="btn btn-sm btn-ghost text-error" data-dialog-open="retirer-question-{{ $faq->uuid }}"><x-admin.icon name="trash" class="size-4" />Retirer<span class="sr-only"> la question {{ $loop->iteration }}</span></button>
                                        <x-admin.confirm-modal id="retirer-question-{{ $faq->uuid }}" title="Retirer cette question ?" method="delete"
                                            :action="route('admin.services.faqs.destroy', [$service, $faq])" submit="Retirer la question" style="error"
                                            warning="La question disparaît de la fiche, du portail et de l’application. Les questions suivantes remontent d’un rang." />
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ol>
                @if ($canReorder && $service->faqs->count() > 1)
                    @include('admin.services.partials.order-form', [
                        'id' => 'ordre-des-questions',
                        'title' => 'Modifier l’ordre des questions',
                        'help' => 'Ordre d’affichage des questions de cette fiche. Déplacez-les avec Monter et Descendre, puis enregistrez.',
                        'submit' => 'Enregistrer l’ordre des questions',
                        'action' => route('admin.services.faqs.reorder', $service),
                        'items' => $service->faqs->map(fn ($faq) => ['uuid' => $faq->uuid, 'label' => $faq->question_fr, 'detail' => $faq->is_published ? 'Publiée' : 'Masquée'])->values()->all(),
                    ])
                @endif
            @endif
        </x-admin.panel>

        <x-admin.panel id="documents">
            @include('admin.services.partials.panel-heading', ['heading' => 'Documents liés'])
            @if ($service->documents->isEmpty())
                <p class="text-base-content/70">Aucun document lié à cette fiche.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table table-zebra">
                        <caption class="sr-only">Documents liés</caption>
                        <thead>
                            <tr><th scope="col">Titre</th><th scope="col">Type</th><th scope="col">Publication</th><th scope="col">Fichier</th>@if ($canUpdate)<th scope="col"><span class="sr-only">Actions</span></th>@endif</tr>
                        </thead>
                        <tbody>
                            @foreach ($service->documents as $document)
                                <tr class="align-top">
                                    <td class="min-w-48 break-words">
                                        @can('viewAny', App\Models\Document::class)
                                            <a class="link link-hover font-semibold" href="{{ route('admin.documents.show', $document) }}">@include('admin.services.partials.text', ['text' => $document->title_fr])</a>
                                        @else
                                            @include('admin.services.partials.text', ['text' => $document->title_fr])
                                        @endcan
                                        @if (filled($document->title_en))
                                            <span class="block text-sm text-base-content/70" lang="en">{{ $document->title_en }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap">{{ $document->kind?->label() ?? 'Non renseigné' }}</td>
                                    <td>{!! $published($document->is_published) !!}</td>
                                    <td class="whitespace-nowrap">
                                        @if ($document->path === null)
                                            <span class="badge badge-warning badge-outline badge-sm">Fichier à fournir</span>
                                        @elseif (($canReadDocument = auth()->user()->can('viewAny', App\Models\Document::class)) || $document->is_published)
                                            {{-- Agent des documents : son téléchargement, publié ou non ; sinon l'adresse publique d'un document publié. --}}
                                            <a class="link link-primary inline-flex items-center gap-1" href="{{ $canReadDocument ? route('admin.documents.download', $document) : route('documents.download', $document) }}">
                                                <x-admin.icon name="download" class="size-4" />Télécharger<span class="sr-only"> {{ $document->title_fr }}</span>
                                            </a>
                                            @if ($size = ServiceSheet::size($document->size))<span class="text-sm text-base-content/70">({{ $size }})</span>@endif
                                        @else
                                            Déposé{{ ($size = ServiceSheet::size($document->size)) ? ' ('.$size.')' : '' }}
                                        @endif
                                    </td>
                                    @if ($canUpdate)
                                        <td class="text-right">
                                            <button type="button" class="btn btn-sm btn-ghost" data-dialog-open="detacher-{{ $document->uuid }}">Détacher<span class="sr-only"> {{ $document->title_fr }}</span></button>
                                            <x-admin.confirm-modal id="detacher-{{ $document->uuid }}" title="Détacher ce document de la fiche ?" method="delete"
                                                :action="route('admin.services.documents.unlink', [$service, $document])" submit="Détacher" style="neutral"
                                                warning="Le document n’apparaît plus sur cette fiche. Il reste dans la bibliothèque des documents, avec son fichier et sa publication." />
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($canUpdate)
                <form method="post" action="{{ route('admin.services.documents.link', $service) }}" class="flex flex-wrap items-end gap-3 border-t border-base-300 pt-4" data-once>
                    @csrf
                    @if ($unlinkedDocuments->isEmpty())
                        <p class="text-sm text-base-content/70">Aucun document sans fiche à lier. Le dépôt des fichiers relève du module Documents.</p>
                    @else
                        <div class="min-w-0 flex-1">
                            <x-admin.form-field name="document" type="select" label="Lier un document sans fiche" placeholder="Choisir un document" required
                                :options="$unlinkedDocuments->mapWithKeys(fn ($document) => [$document->uuid => $document->title_fr.' — '.($document->kind?->label() ?? 'Type non renseigné').($document->path === null ? ' (fichier à fournir)' : '')])->all()" />
                        </div>
                        <button class="btn btn-primary">Lier à la fiche</button>
                    @endif
                </form>
            @endif
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.panel title="Publication">
                <dl class="grid gap-3">
                    <div><dt class="text-sm text-base-content/70">Statut</dt><dd>{!! $published($service->is_published) !!}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Ordre d’affichage</dt><dd class="tabular-nums">{{ $service->position ?? 'Non renseigné' }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Catégorie</dt><dd>{{ $service->category->label() }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Demande en ligne</dt><dd>{{ $service->requires_account ? 'Compte requis' : 'Sans compte' }}</dd></div>
                    <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Adresse publique</dt><dd>/services/{{ $service->slug }}</dd></div>
                </dl>
                @if ($portalUrl)
                    <a class="link link-primary inline-flex items-center gap-1 self-start" href="{{ $portalUrl }}" target="_blank" rel="noopener noreferrer">Voir sur le portail<x-admin.icon name="external" class="size-4" /><span class="sr-only">(nouvel onglet)</span></a>
                @else
                    <p class="text-sm text-base-content/70">Fiche masquée : absente de l’accueil, des menus et de l’application mobile.</p>
                @endif
                @if ($canPublish)
                    @if ($service->is_published)
                        <button type="button" class="btn btn-outline" data-dialog-open="depublier-fiche">Masquer la fiche</button>
                        <x-admin.confirm-modal id="depublier-fiche" title="Masquer « {{ $service->title_fr }} » ?" :action="route('admin.services.unpublish', $service)"
                            submit="Masquer la fiche" style="neutral"
                            warning="La fiche disparaît de l’accueil, des menus, de l’aide et de l’application mobile. Ses pièces restent exigées pour le BSC." />
                    @else
                        <button type="button" class="btn btn-accent font-bold" data-dialog-open="publier-fiche">Publier la fiche</button>
                        <x-admin.confirm-modal id="publier-fiche" title="Publier « {{ $service->title_fr }} » ?" :action="route('admin.services.publish', $service)"
                            submit="Publier la fiche" style="success"
                            :warning="$pendingFr === [] ? null : 'Rubriques encore à fournir en français : '.implode(', ', $pendingFr).'. Elles paraîtront telles quelles.'">
                            <p>La fiche apparaîtra sur l’accueil, dans les menus et dans l’application mobile.</p>
                        </x-admin.confirm-modal>
                    @endif
                @endif
            </x-admin.panel>

            <x-admin.panel>
                @include('admin.services.partials.panel-heading', ['heading' => 'Informations pratiques', 'link' => $canUpdate ? route('admin.services.edit', $service).'#reglages' : null, 'linkLabel' => 'Modifier'])
                <dl class="grid gap-3">
                    <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Frais</dt><dd>@include('admin.services.partials.text', ['text' => $service->fee_note])</dd></div>
                    <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Délai</dt><dd>@include('admin.services.partials.text', ['text' => $service->delay_note])</dd></div>
                    <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Image de couverture</dt><dd>{{ $service->cover_path ? 'Déposée' : 'Aucune' }}</dd></div>
                </dl>
            </x-admin.panel>

            <x-admin.panel title="À compléter">
                @foreach (['Français' => $pendingFr, 'Anglais' => $pendingEn] as $language => $pending)
                    <div>
                        <p class="text-sm text-base-content/70">{{ $language }}</p>
                        <p>{{ $pending === [] ? 'Rien à compléter.' : implode(', ', $pending) }}</p>
                    </div>
                @endforeach
            </x-admin.panel>

            @if ($previous)
                <a class="btn btn-ghost self-start" href="{{ route('admin.services.show', $previous) }}">Fiche précédente</a>
            @endif
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
