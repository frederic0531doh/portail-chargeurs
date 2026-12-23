@extends('layouts.admin', ['title' => 'Documents', 'breadcrumbs' => [['label' => 'Documents']]])

@php
    use App\Support\Admin\DocumentSheet;
    use App\Support\Admin\DocumentState;
    use App\Support\Admin\ServiceSheet;
@endphp

@section('content')
    <x-admin.page-header eyebrow="Contenus" title="Documents"
        subtitle="Procédures, guides, formulaires et textes réglementaires proposés au téléchargement. Un document est déposé non publié.">
        @can('create', App\Models\Document::class)
            <a class="btn btn-accent font-bold" href="{{ route('admin.documents.create') }}"><x-admin.icon name="plus" class="size-4" />Nouveau document</a>
        @endcan
    </x-admin.page-header>

    <x-admin.queue-tabs :statuses="DocumentState::cases()" :counts="$counts" :current="$state?->value" />

    <x-admin.data-table id="documents" caption="Documents à télécharger" :rows="$documents" search="Rechercher un titre"
        :empty="$filtered ? 'Aucun document ne correspond à ces critères.' : 'Aucun document déposé.'"
        :columns="['title' => 'Document', 'kind' => 'Type', 'service' => 'Fiche service', 'size' => 'Taille', 'format' => 'Format', 'state' => 'Publication', 'en' => 'Anglais']">
        <x-slot:filters>
            <x-admin.form-field name="type" type="select" label="Type" :value="$kind?->value" :options="$kinds" placeholder="Tous" />
            <x-admin.form-field name="fiche" type="select" label="Fiche service" :value="$service" :options="$serviceOptions" placeholder="Toutes" />
        </x-slot:filters>
        @foreach ($documents as $document)
            <tr>
                <th scope="row" class="min-w-56 break-words">
                    <a class="link link-hover font-semibold" href="{{ route('admin.documents.show', $document) }}">{{ $document->title_fr }}</a>
                </th>
                <td class="whitespace-nowrap">{{ $document->kind?->label() ?? 'Non renseigné' }}</td>
                <td class="text-sm">
                    @if ($document->service)
                        {{ $document->service->code ?: $document->service->title_fr }}
                    @else
                        <span class="text-base-content/70">Sans fiche</span>
                    @endif
                </td>
                <td class="whitespace-nowrap tabular-nums">{{ ServiceSheet::size($document->size) ?? '—' }}</td>
                <td class="whitespace-nowrap">
                    @if ($format = DocumentSheet::format($document))
                        {{ $format }}
                    @else
                        <span class="badge badge-warning badge-outline badge-sm whitespace-nowrap">Fichier à fournir</span>
                    @endif
                </td>
                <td><x-admin.status-badge :status="DocumentState::of($document)" /></td>
                <td>
                    @if (blank($document->title_en))
                        <span class="badge badge-warning badge-outline badge-sm whitespace-nowrap">À fournir</span>
                    @else
                        <span class="badge badge-success badge-outline badge-sm whitespace-nowrap">Traduit</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
