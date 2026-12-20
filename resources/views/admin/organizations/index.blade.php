@extends('layouts.admin', ['title' => 'Comptes et structures', 'breadcrumbs' => [['label' => 'Comptes et structures']]])

@section('content')
    <x-admin.page-header eyebrow="Chargeurs" title="Comptes et structures" subtitle="Structures à vérifier d’abord, les plus anciennes en tête." />

    @if ($verifiedToReview)
        <div class="alert alert-warning" role="note">
            <span class="font-medium">{{ $verifiedToReview === 1 ? '1 structure déjà vérifiée a des pièces à contrôler.' : $verifiedToReview.' structures déjà vérifiées ont des pièces à contrôler.' }}</span>
            <a class="btn btn-sm" href="{{ $verifiedToReviewUrl }}">Afficher</a>
        </div>
    @endif

    <x-admin.queue-tabs :statuses="\App\Enums\VerificationStatus::cases()" :counts="$counts" :current="$status?->value" />

    <x-admin.data-table id="structures" caption="Structures des chargeurs" :rows="$organizations" :sort="$sort" search="Nom, NCC, RCCM ou membre" empty="Aucune structure ne correspond à cette recherche."
        :columns="['legal_name' => ['label' => 'Raison sociale', 'sortable' => true], 'ids' => 'NCC et RCCM', 'status' => 'Statut', 'documents' => 'Pièces', 'waiting_since' => ['label' => 'En attente depuis', 'sortable' => true], 'created_at' => ['label' => 'Inscrite le', 'sortable' => true]]">
        <x-slot:filters>
            <x-admin.form-field name="pieces" type="select" label="Pièces" :value="$pieces" :options="$piecesOptions" placeholder="Toutes" />
        </x-slot:filters>
        @foreach ($organizations as $organization)
            @php($pending = $organization->verification_status === \App\Enums\VerificationStatus::Pending)
            <tr>
                <th scope="row" class="min-w-48">
                    <a class="link link-primary break-words" href="{{ route('admin.organizations.show', $organization) }}">{{ $organization->legal_name }}</a>
                    <span class="block text-sm font-normal text-base-content/70">{{ $organization->profile->label() }}</span>
                </th>
                <td class="whitespace-nowrap">{{ $organization->ncc }}<span class="block text-sm text-base-content/70">{{ $organization->rccm ?? 'RCCM non renseigné' }}</span></td>
                <td><x-admin.status-badge :status="$organization->verification_status" /></td>
                <td class="whitespace-nowrap">
                    {{ $organization->documents_count ?: 'Aucune' }}
                    @if ($organization->documents_to_review_count && ($pending || $organization->isVerified()))
                        <span class="badge badge-sm badge-warning font-semibold">{{ $organization->documents_to_review_count }} à contrôler</span>
                    @endif
                </td>
                <td><x-admin.age-badge :since="$pending ? $organization->waiting_since : null" /></td>
                <td class="whitespace-nowrap">{{ \App\Support\DisplayDate::format($organization->created_at, 'DD/MM/YYYY') }}</td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
