@extends('layouts.admin', ['title' => $module->label(), 'breadcrumbs' => [['label' => $module->label()]]])

@php
    use App\Models\FieldRequest;
    use App\Support\Admin\FieldQueue;
    use App\Support\DisplayDate;

    $onlyMine = $filters['agent'] === FieldQueue::MINE;
    $index = $module->ability().'.index';
@endphp

@section('content')
    <x-admin.page-header eyebrow="Terrain" :title="$module->label()" subtitle="Demandes à instruire d’abord, les plus anciennes en tête. Délais cibles : [à fournir] par l’OIC.">
        <a @class(['btn', 'btn-primary' => $onlyMine, 'btn-outline btn-primary' => ! $onlyMine]) @if ($onlyMine) aria-current="true" @endif
            href="{{ route($index, $onlyMine ? [] : ['agent' => FieldQueue::MINE]) }}">{{ $onlyMine ? 'Voir toutes les demandes' : 'Mes demandes en cours : '.$mine }}</a>
        <a class="btn btn-neutral btn-outline" href="{{ route($module->ability().'.export', request()->query()) }}"><x-admin.icon name="download" class="size-4" />Exporter (CSV)</a>
    </x-admin.page-header>

    @include('admin.field.partials.nav')

    <x-admin.queue-tabs :statuses="$statuses" :counts="$counts" :current="$status?->value" />

    <x-admin.data-table id="terrain" :caption="'Demandes — '.$module->label()" :rows="$requests" :sort="$sort" search="Référence, structure, marchandise, trajet…" empty="Aucune demande ne correspond à ces critères."
        :columns="['reference' => ['label' => 'Référence', 'sortable' => true], 'organization' => 'Structure', 'requested_for' => ['label' => 'Date souhaitée', 'sortable' => true], 'status' => 'Statut', 'assignee' => 'Instructeur', 'sent_at' => ['label' => 'Envoyée le', 'sortable' => true]]">
        <x-slot:filters>
            <x-admin.form-field name="agent" type="select" label="Instructeur" :value="$filters['agent']" :options="$agents" placeholder="Tous" />
            <x-admin.form-field name="du" type="date" label="Souhaitée du" :value="$filters['du']" />
            <x-admin.form-field name="au" type="date" label="au" :value="$filters['au']" />
        </x-slot:filters>
        @foreach ($requests as $field)
            <tr>
                <th scope="row" class="min-w-44">
                    <x-admin.record-link :record="$field" />
                    @include('admin.field.partials.summary', ['field' => $field])
                </th>
                <td class="min-w-48 break-words">{{ $field->organization->legal_name }}</td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($field->requested_for, 'DD/MM/YYYY HH:mm') ?? '—' }}</td>
                <td><x-admin.status-badge :status="$field->status" /></td>
                <td>{{ $field->assignee?->name ?? '—' }}</td>
                <td class="whitespace-nowrap">
                    {{ DisplayDate::format($field->sent_at, 'DD/MM/YYYY') }}
                    @if (in_array($field->status, FieldQueue::TO_INSTRUCT, true))
                        <span class="block text-sm text-base-content/70">depuis <x-admin.age-badge :since="$field->sent_at" /></span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
