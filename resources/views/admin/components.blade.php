@extends('layouts.admin', ['title' => 'Composants', 'breadcrumbs' => [['label' => 'Composants (local)']]])

@section('content')
    <x-admin.page-header eyebrow="Environnement local" title="Composants d’instruction" subtitle="Exemples en mémoire : aucun dossier réel n’est affiché ni modifié." />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.stat label="Chiffre clé (exemple)" :value="1250" hint="exemple de précision" icon="inbox" />
    </div>

    <section class="flex flex-col gap-4">
        <h2 class="text-2xl font-semibold">File d’attente</h2>
        <x-admin.queue-tabs :statuses="\App\Enums\VerificationStatus::cases()" :counts="['pending' => 1, 'verified' => 1, 'rejected' => 1]" />
        <x-admin.data-table id="demo" caption="Structures d’exemple" :rows="$records" :sort="$sort" search="Rechercher (exemple)" :bulk-action="route('admin.components.store')"
            :columns="['legal_name' => ['label' => 'Structure', 'sortable' => true], 'ncc' => 'NCC', 'status' => 'Statut', 'created_at' => ['label' => 'Ancienneté', 'sortable' => true]]">
            <x-slot:filters>
                <x-admin.form-field name="profil" type="select" label="Profil" :options="\App\Enums\ShipperProfile::options()" placeholder="Tous" />
            </x-slot:filters>
            <x-slot:bulk>
                <input type="hidden" name="reason" value="Exemple"><button class="btn btn-sm btn-primary">Action groupée (exemple)</button>
            </x-slot:bulk>
            @foreach ($records as $row)
                <tr>
                    <x-admin.row-select table="demo" :value="$row->uuid" :label="$row->legal_name" />
                    <th scope="row">{{ $row->legal_name }}</th>
                    <td>{{ $row->ncc }}</td>
                    <td><x-admin.status-badge :status="$row->currentStatus()" /></td>
                    <td><x-admin.age-badge :since="$row->created_at" :target="$loop->first ? 48 : null" /></td>
                </tr>
            @endforeach
        </x-admin.data-table>
    </section>

    <x-admin.record-layout eyebrow="Fiche dossier" :title="$record->legal_name" :status="$record->currentStatus()" :since="$record->created_at">
        <x-admin.panel title="Données">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div><dt class="text-sm text-base-content/70">NCC</dt><dd>{{ $record->ncc }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Profil</dt><dd>{{ $record->profile->label() }}</dd></div>
            </dl>
        </x-admin.panel>
        <x-admin.document-viewer :attachments="$attachments" />
        <x-admin.status-timeline :record="$record" />
        <x-slot:aside><x-admin.action-panel :actions="$actions" /></x-slot:aside>
    </x-admin.record-layout>

    <x-admin.panel title="Formulaire">
        <div class="grid gap-4 lg:grid-cols-2">
            <x-admin.form-field name="exemple" label="Champ texte" hint="Texte d’aide." required />
            <x-admin.form-field name="exemple_actif" type="toggle" label="Interrupteur" />
            <x-admin.translatable-field field="titre" label="Titre" required />
            <x-admin.file-upload name="fichier" label="Fichier" hint="PDF, JPG ou PNG." />
        </div>
    </x-admin.panel>

    <x-admin.panel title="État vide"><x-admin.empty-state title="Aucun dossier à afficher." /></x-admin.panel>
@endsection
