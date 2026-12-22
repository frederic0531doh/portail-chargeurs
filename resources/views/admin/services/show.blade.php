@extends('layouts.admin', ['title' => $service->title_fr, 'breadcrumbs' => [['label' => 'Fiches services', 'url' => route('admin.services.index')], ['label' => $service->code]]])

@php
    use App\Support\Admin\ServiceSheet;

    $published = fn (bool $isPublished) => $isPublished
        ? '<span class="badge badge-success badge-sm whitespace-nowrap">Publiée</span>'
        : '<span class="badge badge-ghost badge-sm whitespace-nowrap">Masquée</span>';
    $pendingFr = ServiceSheet::pending($service, 'fr');
    $pendingEn = ServiceSheet::pending($service, 'en');
    $portalUrl = $service->is_published ? route('services.show', $service) : null;
@endphp

@section('content')
    <x-admin.record-layout eyebrow="Fiche service · {{ $service->code }}" :title="$service->title_fr" :back="route('admin.services.index')"
        back-label="Retour aux fiches" aside-label="Publication de la fiche" :next="$next ? route('admin.services.show', $next) : null">

        @include('admin.services.partials.read-only')

        <x-admin.panel title="Présentation">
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

        <x-admin.panel title="Comment l’obtenir">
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

        <x-admin.panel title="Pièces à fournir">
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

        <x-admin.panel title="Questions fréquentes">
            @if ($service->faqs->isEmpty())
                <p class="text-base-content/70">Aucune question enregistrée.</p>
            @else
                <p class="text-sm text-base-content/70">Sur le portail, une question publiée n’apparaît que si la question et la réponse sont complètes.</p>
                <ol class="divide-y divide-base-300">
                    @foreach ($service->faqs as $faq)
                        <li class="flex flex-col gap-2 py-3 first:pt-0 last:pb-0">
                            <p class="flex flex-wrap items-center gap-2">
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
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-admin.panel title="Documents liés">
            @if ($service->documents->isEmpty())
                <p class="text-base-content/70">Aucun document lié à cette fiche.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table table-zebra">
                        <caption class="sr-only">Documents liés</caption>
                        <thead>
                            <tr><th scope="col">Titre</th><th scope="col">Type</th><th scope="col">Publication</th><th scope="col">Fichier</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($service->documents as $document)
                                <tr class="align-top">
                                    <td class="min-w-48 break-words">
                                        @include('admin.services.partials.text', ['text' => $document->title_fr])
                                        @if (filled($document->title_en))
                                            <span class="block text-sm text-base-content/70" lang="en">{{ $document->title_en }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap">{{ $document->kind?->label() ?? 'Non renseigné' }}</td>
                                    <td>{!! $published($document->is_published) !!}</td>
                                    <td class="whitespace-nowrap">
                                        @if ($document->path === null)
                                            <span class="badge badge-warning badge-outline badge-sm">Fichier à fournir</span>
                                        @elseif ($document->is_published && $service->is_published)
                                            <a class="link link-primary inline-flex items-center gap-1" href="{{ route('services.document', [$service, $document]) }}">
                                                <x-admin.icon name="download" class="size-4" />Télécharger<span class="sr-only"> {{ $document->title_fr }}</span>
                                            </a>
                                            @if ($size = ServiceSheet::size($document->size))<span class="text-sm text-base-content/70">({{ $size }})</span>@endif
                                        @else
                                            Déposé{{ ($size = ServiceSheet::size($document->size)) ? ' ('.$size.')' : '' }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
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
            </x-admin.panel>

            <x-admin.panel title="Informations pratiques">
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
