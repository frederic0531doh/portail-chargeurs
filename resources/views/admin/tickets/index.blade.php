@extends('layouts.admin', ['title' => 'Assistance', 'breadcrumbs' => [['label' => 'Assistance']]])

@php
    use App\Support\Admin\TicketQueue;
    use App\Support\DisplayDate;

    $open = $tab->isOpen();
    $columns = [
        'reference' => 'Ticket',
        'requester' => 'Demandeur',
        'service' => 'Service',
        'status' => 'Statut',
        'assignee' => 'Agent',
        'created_at' => ['label' => $open ? 'Ancienneté' : 'Ouvert le', 'sortable' => true],
        'updated_at' => ['label' => 'Dernière activité', 'sortable' => true],
    ];
@endphp

@section('content')
    <x-admin.page-header eyebrow="Relation" title="Assistance"
        subtitle="Tickets des chargeurs et des invités, les plus anciens en tête. Délai cible de réponse : {{ $target ? $target.' heures' : '[à fournir] par l’OIC' }}." />

    <x-admin.queue-tabs :statuses="TicketQueue::cases()" :counts="$counts" :current="$tab->value" :all="false" />

    <x-admin.data-table id="tickets" :caption="'Tickets — '.$tab->label()" :rows="$tickets" :sort="$sort" search="Référence, sujet ou e-mail"
        empty="Aucun ticket dans cet onglet." :columns="$columns">
        <x-slot:filters>
            <x-admin.form-field name="service" type="select" label="Service" :value="$service" :options="$services" placeholder="Tous les services" />
            <x-admin.form-field name="agent" type="select" label="Assignation" :value="$agent" :options="$agents" placeholder="Tous" />
        </x-slot:filters>
        @foreach ($tickets as $ticket)
            <tr>
                <th scope="row" class="min-w-56">
                    <a class="link link-primary whitespace-nowrap" href="{{ route('admin.tickets.show', $ticket) }}">{{ $ticket->reference }}</a>
                    <span class="block font-normal break-words">{{ $ticket->subject }}</span>
                </th>
                <td class="min-w-44 break-words">
                    {{ $ticket->name }}
                    <span class="block text-sm text-base-content/70">{{ $ticket->isGuest() ? 'Invité, sans compte' : ($ticket->organization?->legal_name ?? 'Structure supprimée') }}</span>
                </td>
                <td class="min-w-32">{{ $ticket->service?->title_fr ?? '—' }}</td>
                <td><x-admin.status-badge :status="$ticket->status" /></td>
                <td class="whitespace-nowrap">{{ $ticket->assignee?->name ?? 'Sans agent' }}</td>
                <td>
                    @if ($open)
                        <x-admin.age-badge :since="$ticket->created_at" :target="$target" />
                    @else
                        <span class="whitespace-nowrap tabular-nums">{{ DisplayDate::format($ticket->created_at, 'DD/MM/YYYY HH:mm') }}</span>
                    @endif
                </td>
                <td class="whitespace-nowrap tabular-nums">{{ DisplayDate::format($ticket->updated_at, 'DD/MM/YYYY HH:mm') }}</td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
