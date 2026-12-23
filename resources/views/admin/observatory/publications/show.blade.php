@extends('layouts.admin', ['title' => $publication->title_fr, 'breadcrumbs' => [['label' => 'Observatoire', 'url' => route('admin.observatory.index')], ['label' => $publication->title_fr]]])

@php
    use App\Support\Admin\PublicationEvent;
    use App\Support\Admin\PublicationState;
    use App\Support\Admin\ServiceSheet;
    use App\Support\Admin\UploadLimit;
    use App\Support\DisplayDate;

    $date = fn ($value, string $format = 'DD/MM/YYYY HH:mm') => DisplayDate::format($value, $format);
    $user = auth()->user();
    $canUpdate = $user->can('update', $publication);
    $canPublish = $user->can('publish', $publication);
    $canDelete = $user->can('delete', $publication);
    $tooLarge = UploadLimit::isTooLargeReturn(request());
    $maxKb = (int) config('portail.observatory.max_kb');
@endphp

@section('content')
    <x-admin.record-layout eyebrow="Observatoire · {{ $publication->kind->label() }}" :title="$publication->title_fr" :status="$state"
        :back="route('admin.observatory.index')" back-label="Retour aux publications" aside-label="Publication">

        <x-admin.panel>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">Publication</h2>
                @if ($canUpdate)
                    <a class="btn btn-sm btn-outline btn-primary" href="{{ route('admin.observatory.publications.edit', $publication) }}"><x-admin.icon name="pencil" class="size-4" />Modifier</a>
                @endif
            </div>
            <dl class="grid gap-4 md:grid-cols-2">
                @foreach (['title' => 'Titre', 'summary' => 'Résumé'] as $field => $label)
                    @foreach (['fr' => 'français', 'en' => 'anglais'] as $locale => $language)
                        <div class="min-w-0" lang="{{ $locale }}">
                            <dt class="text-sm text-base-content/70">{{ $label }} ({{ $language }})</dt>
                            <dd @class(['break-words whitespace-pre-line', 'font-semibold' => $field === 'title'])>
                                @if (filled($text = $publication->getAttribute($field.'_'.$locale))){{ $text }}@else<span class="badge badge-warning badge-outline badge-sm">À fournir</span>@endif
                            </dd>
                        </div>
                    @endforeach
                @endforeach
                <div><dt class="text-sm text-base-content/70">Type</dt><dd>{{ $publication->kind->label() }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Date de publication</dt><dd class="tabular-nums">{{ $date($publication->published_at, 'DD/MM/YYYY') ?? 'Le jour de la publication' }}</dd></div>
                <div class="md:col-span-2"><dt class="text-sm text-base-content/70">Visibilité</dt>
                    <dd>{{ $publication->is_public ? 'Visible par les visiteurs, sans compte' : 'Réservée aux chargeurs connectés' }}</dd></div>
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Fichier" id="fichier">
            @if (! $hasFile)
                <div class="alert alert-warning" role="note"><span class="font-medium">Fichier introuvable sur le serveur : remplacez-le avant de publier.</span></div>
            @endif
            <dl class="grid gap-3 sm:grid-cols-3">
                <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Nom d’origine</dt><dd>{{ $publication->original_name ?? '—' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Format</dt><dd>PDF</dd></div>
                <div><dt class="text-sm text-base-content/70">Taille</dt><dd class="tabular-nums">{{ ServiceSheet::size($publication->size) ?? '—' }}</dd></div>
            </dl>
            @if ($hasFile)
                <a class="btn btn-sm btn-outline self-start" href="{{ route('admin.observatory.publications.download', $publication) }}"><x-admin.icon name="download" class="size-4" />Télécharger le fichier</a>
            @endif

            @if ($canUpdate)
                <form method="post" action="{{ route('admin.observatory.publications.file', $publication) }}" enctype="multipart/form-data" class="flex flex-col gap-3 border-t border-base-300 pt-4" data-once>
                    @csrf
                    @method('put')
                    <x-admin.file-upload name="file" label="Remplacer le fichier" accept=".pdf,application/pdf" required
                        :hint="'PDF, '.UploadLimit::label(UploadLimit::effectiveBytes($maxKb)).' au plus.'"
                        :max-bytes="UploadLimit::effectiveBytes($maxKb)"
                        :error="$tooLarge && ! $errors->has('file') ? UploadLimit::tooLargeMessage() : null" />
                    <p class="text-sm text-base-content/70">La publication garde son adresse et sa publication ; l’ancien fichier est supprimé.</p>
                    <button class="btn btn-primary self-start">Remplacer le fichier</button>
                </form>
            @endif
        </x-admin.panel>

        <x-admin.panel title="Historique">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        @php($type = PublicationEvent::from($event->action))
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ $type->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ $date($event->created_at) }}</time>
                            </div>
                            @foreach ($type->details($event->changes) as $detail)
                                <p class="text-sm break-words">{{ $detail }}</p>
                            @endforeach
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? 'un compte supprimé' }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.panel title="Publication">
                <dl class="grid gap-3">
                    <div><dt class="text-sm text-base-content/70">Statut</dt><dd><x-admin.status-badge :status="$state" /></dd></div>
                    <div><dt class="text-sm text-base-content/70">Déposée le</dt><dd class="tabular-nums">{{ $date($publication->created_at) ?? '—' }}</dd></div>
                </dl>

                @if ($canPublish)
                    @if ($publication->is_published)
                        <button type="button" class="btn btn-outline" data-dialog-open="depublier-publication">Retirer de la publication</button>
                        <x-admin.confirm-modal id="depublier-publication" title="Retirer « {{ $publication->title_fr }} » de la publication ?" :action="route('admin.observatory.publications.unpublish', $publication)"
                            submit="Retirer de la publication" style="neutral" warning="La publication n’est plus lue ni téléchargée hors de l’administration." />
                    @elseif (! $hasFile)
                        <button type="button" class="btn btn-disabled" disabled aria-describedby="publication-indisponible">Publier</button>
                        <p id="publication-indisponible" class="text-sm">{{ __('domain.observatory_file_missing') }}</p>
                    @else
                        <button type="button" class="btn btn-accent font-bold" data-dialog-open="publier-publication">Publier</button>
                        <x-admin.confirm-modal id="publier-publication" title="Publier « {{ $publication->title_fr }} » ?" :action="route('admin.observatory.publications.publish', $publication)"
                            submit="Publier" style="success"
                            :warning="blank($publication->title_en) ? 'Le titre anglais est encore à fournir : les visiteurs anglophones verront le titre français.' : null">
                            <p>La publication sera proposée {{ $publication->is_public ? 'à tous les visiteurs' : 'aux chargeurs connectés' }}, sur le portail et dans l’application{{ $publication->published_at?->isFuture() ? ', à partir du '.$date($publication->published_at, 'DD/MM/YYYY') : '' }}.</p>
                        </x-admin.confirm-modal>
                    @endif
                @endif

                @if ($canDelete)
                    <button type="button" class="btn btn-ghost text-error" data-dialog-open="supprimer-publication"><x-admin.icon name="trash" class="size-4" />Supprimer la publication</button>
                    <x-admin.confirm-modal id="supprimer-publication" title="Supprimer « {{ $publication->title_fr }} » ?" :action="route('admin.observatory.publications.destroy', $publication)" method="delete"
                        submit="Supprimer la publication" style="error"
                        warning="La publication disparaît du portail, de l’application et de cette liste ; son adresse ne répond plus. Le fichier est conservé sur le serveur." />
                @endif
            </x-admin.panel>
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
