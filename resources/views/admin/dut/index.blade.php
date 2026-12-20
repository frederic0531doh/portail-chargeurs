@extends('layouts.admin', ['title' => 'DUT', 'breadcrumbs' => [['label' => 'DUT']]])

@php
    use App\Support\Admin\DutRegister;
    use App\Support\DisplayDate;
@endphp

@section('content')
    <x-admin.page-header eyebrow="Plateformes" title="DUT" subtitle="Documents émis par les chargeurs, les plus récents en tête. Aucun contrôle de l’OIC n’est attendu." />

    <x-admin.queue-tabs :statuses="$statuses" :counts="$counts" :current="$status?->value" />

    <x-admin.data-table id="dut" caption="DUT émis" :rows="$duts" :sort="$sort" search="Immatriculation ou référence" empty="Aucun DUT ne correspond à ces critères."
        :columns="['reference' => ['label' => 'Référence', 'sortable' => true], 'organization' => 'Structure', 'plates' => 'Immatriculation', 'route' => 'Transport', 'departure_at' => ['label' => 'Départ prévu', 'sortable' => true], 'status' => 'Statut', 'issued_at' => ['label' => 'Émis le', 'sortable' => true]]">
        <x-slot:filters>
            <x-admin.form-field name="du" type="date" label="Émis du" :value="$from" />
            <x-admin.form-field name="au" type="date" label="au" :value="$to" />
        </x-slot:filters>
        @foreach ($duts as $dut)
            <tr>
                <th scope="row" class="whitespace-nowrap"><x-admin.record-link :record="$dut" /></th>
                <td class="min-w-40 break-words">{{ $dut->organization->legal_name }}</td>
                <td class="whitespace-nowrap">
                    {{ $dut->tractor_plate ?? '—' }}
                    @if ($dut->trailer_plate)<span class="block text-sm text-base-content/70">Remorque {{ $dut->trailer_plate }}</span>@endif
                </td>
                <td class="min-w-40 break-words">
                    <span class="whitespace-nowrap">{{ $dut->origin ?? '—' }} →</span> <span class="whitespace-nowrap">{{ $dut->destination ?? '—' }}</span>
                    @if ($dut->carrier_name)<span class="block text-sm text-base-content/70">{{ $dut->carrier_name }}</span>@endif
                </td>
                <td class="whitespace-nowrap">{{ DutRegister::departure($dut) ?? '—' }}</td>
                <td><x-admin.status-badge :status="$dut->status" /></td>
                <td class="whitespace-nowrap">{{ DisplayDate::format($dut->issued_at, 'DD/MM/YYYY HH:mm') ?? '—' }}</td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
