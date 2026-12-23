@extends('layouts.admin', ['title' => $document->title_fr, 'breadcrumbs' => [['label' => 'Documents', 'url' => route('admin.documents.index')], ['label' => $document->title_fr]]])

@php
    use App\Support\Admin\DocumentEvent;
    use App\Support\Admin\DocumentSheet;
    use App\Support\Admin\ServiceSheet;
    use App\Support\Admin\UploadLimit;
    use App\Support\DisplayDate;

    $date = fn ($value) => DisplayDate::format($value, 'DD/MM/YYYY HH:mm');
    $canUpdate = auth()->user()->can('update', $document);
    $canPublish = auth()->user()->can('publish', $document);
    $canDelete = auth()->user()->can('delete', $document);
    $canSeeService = $document->service && auth()->user()->can('admin.services');
    $format = DocumentSheet::format($document);
    $tooLarge = UploadLimit::isTooLargeReturn(request());
@endphp

@section('content')
    <x-admin.record-layout eyebrow="Documents · {{ $document->kind?->label() ?? 'Type non renseigné' }}" :title="$document->title_fr" :status="$state"
        :back="route('admin.documents.index')" back-label="Retour aux documents" aside-label="Publication du document">

        <x-admin.panel>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">Document</h2>
                @if ($canUpdate)
                    <a class="btn btn-sm btn-outline btn-primary" href="{{ route('admin.documents.edit', $document) }}"><x-admin.icon name="pencil" class="size-4" />Modifier les textes et la fiche</a>
                @endif
            </div>
            <dl class="grid gap-4 md:grid-cols-2">
                @foreach (['fr' => 'Titre (français)', 'en' => 'Titre (anglais)'] as $locale => $label)
                    <div class="min-w-0" lang="{{ $locale }}">
                        <dt class="text-sm text-base-content/70">{{ $label }}</dt>
                        <dd class="break-words font-semibold">
                            @if (filled($text = $document->getAttribute('title_'.$locale)))
                                {{ $text }}
                            @else
                                <span class="badge badge-warning badge-outline badge-sm whitespace-nowrap">À fournir</span>
                            @endif
                        </dd>
                    </div>
                @endforeach
                <div><dt class="text-sm text-base-content/70">Type</dt><dd>{{ $document->kind?->label() ?? 'Non renseigné' }}</dd></div>
                <div>
                    <dt class="text-sm text-base-content/70">Fiche service</dt>
                    <dd>
                        @if ($canSeeService)
                            <a class="link link-primary" href="{{ route('admin.services.show', $document->service) }}">{{ $document->service->code }} — {{ $document->service->title_fr }}</a>
                        @elseif ($document->service)
                            {{ $document->service->code }} — {{ $document->service->title_fr }}
                        @else
                            <span class="text-base-content/70">Sans fiche</span>
                        @endif
                    </dd>
                </div>
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Fichier" id="fichier">
            @if (blank($document->path))
                <div class="alert alert-warning" role="note"><span class="font-medium">Fichier à fournir : aucun fichier n’est enregistré pour ce document.</span></div>
            @elseif (! $hasFile)
                <div class="alert alert-warning" role="note"><span class="font-medium">Fichier introuvable sur le serveur : remplacez-le pour proposer ce document au téléchargement.</span></div>
            @endif
            <dl class="grid gap-3 sm:grid-cols-3">
                <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Nom d’origine</dt><dd>{{ $document->original_name ?? '—' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Format</dt><dd>{{ $format ?? '—' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Taille</dt><dd class="tabular-nums">{{ ServiceSheet::size($document->size) ?? '—' }}</dd></div>
            </dl>
            @if ($hasFile)
                <div class="flex flex-wrap items-center gap-3">
                    <a class="btn btn-sm btn-outline" href="{{ route('admin.documents.download', $document) }}"><x-admin.icon name="download" class="size-4" />Télécharger le fichier</a>
                    @if ($document->isDownloadable())
                        <a class="link link-primary inline-flex items-center gap-1 break-all" href="{{ $document->url() }}" target="_blank" rel="noopener">
                            <x-admin.icon name="external" class="size-4" />Adresse publique<span class="sr-only"> (nouvel onglet)</span>
                        </a>
                    @else
                        <span class="text-sm text-base-content/70">Non publié : aucune adresse publique.</span>
                    @endif
                </div>
            @endif

            @if ($canUpdate)
                <form method="post" action="{{ route('admin.documents.file', $document) }}" enctype="multipart/form-data" class="flex flex-col gap-3 border-t border-base-300 pt-4" data-once>
                    @csrf
                    @method('put')
                    <x-admin.file-upload name="file" :label="$document->path ? 'Remplacer le fichier' : 'Déposer le fichier'" :accept="DocumentSheet::accept()" :hint="DocumentSheet::fileHint()" required
                        :max-bytes="UploadLimit::effectiveBytes((int) config('portail.documents.max_kb'))"
                        :error="$tooLarge && ! $errors->has('file') ? UploadLimit::tooLargeMessage() : null" />
                    <p class="text-sm text-base-content/70">Le document garde son adresse et sa publication ; l’ancien fichier est supprimé.</p>
                    <button class="btn btn-primary self-start">{{ $document->path ? 'Remplacer le fichier' : 'Déposer le fichier' }}</button>
                </form>
            @endif
        </x-admin.panel>

        <x-admin.panel title="Historique">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ DocumentEvent::from($event->action)->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ $date($event->created_at) }}</time>
                            </div>
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? 'un compte supprimé' }}</p>
                            @include('admin.documents.partials.event-details')
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.panel title="Publication">
                <dl class="grid gap-3">
                    <div><dt class="text-sm text-base-content/70">Statut</dt><dd><x-admin.status-badge :status="$state" /></dd></div>
                    <div><dt class="text-sm text-base-content/70">Déposé le</dt><dd class="tabular-nums">{{ $date($document->created_at) ?? '—' }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Dernière modification</dt><dd class="tabular-nums">{{ $date($document->updated_at) ?? '—' }}</dd></div>
                </dl>

                @if ($canPublish)
                    @if ($document->is_published)
                        <button type="button" class="btn btn-outline" data-dialog-open="depublier-document">Retirer de la publication</button>
                        <x-admin.confirm-modal id="depublier-document" title="Retirer « {{ $document->title_fr }} » de la publication ?" :action="route('admin.documents.unpublish', $document)"
                            submit="Retirer de la publication" style="neutral"
                            warning="Le document n’est plus proposé au téléchargement : son adresse publique ne répond plus." />
                    @elseif (! $hasFile)
                        <button type="button" class="btn btn-disabled" disabled aria-describedby="publication-indisponible">Publier le document</button>
                        <p id="publication-indisponible" class="text-sm">{{ __('domain.document_file_missing') }}</p>
                    @else
                        <button type="button" class="btn btn-accent font-bold" data-dialog-open="publier-document">Publier le document</button>
                        <x-admin.confirm-modal id="publier-document" title="Publier « {{ $document->title_fr }} » ?" :action="route('admin.documents.publish', $document)"
                            submit="Publier le document" style="success"
                            :warning="blank($document->title_en) ? 'Le titre anglais est encore à fournir : les visiteurs anglophones verront le titre français.' : null">
                            <p>Le document sera proposé au téléchargement à tous, sur le portail et dans l’application{{ $document->service ? ", sur la fiche ".$document->service->code : "" }}.</p>
                        </x-admin.confirm-modal>
                    @endif
                @endif

                @if ($canDelete)
                    <button type="button" class="btn btn-ghost text-error" data-dialog-open="supprimer-document"><x-admin.icon name="trash" class="size-4" />Supprimer le document</button>
                    <x-admin.confirm-modal id="supprimer-document" title="Supprimer « {{ $document->title_fr }} » ?" :action="route('admin.documents.destroy', $document)" method="delete"
                        submit="Supprimer le document" style="error"
                        warning="Le document disparaît du portail, de l’application et de cette liste ; son adresse ne répond plus. Le fichier est conservé sur le serveur." />
                @endif
            </x-admin.panel>
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
