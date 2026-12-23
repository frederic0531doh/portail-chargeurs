@extends('layouts.admin', ['title' => 'Séminaires', 'breadcrumbs' => [['label' => 'Séminaires']]])

@php
    use App\Support\Admin\SeminarQueue;
    use App\Support\Admin\SeminarSessionState;
    use App\Support\DisplayDate;
    use App\Support\Money;
@endphp

@section('content')
    <x-admin.page-header eyebrow="Accompagnement" title="Séminaires de formation"
        subtitle="Sessions, inscriptions et présence. Une session est créée non publiée ; tarifs et mentions de l’attestation : [à fournir] par l’OIC.">
        @can('create', App\Models\SeminarSession::class)
            <a class="btn btn-accent font-bold" href="{{ route('admin.seminars.create') }}"><x-admin.icon name="plus" class="size-4" />Nouvelle session</a>
        @endcan
    </x-admin.page-header>

    <x-admin.queue-tabs :statuses="SeminarQueue::cases()" :counts="$counts" :current="$tab->value" :all="false" />

    <x-admin.data-table id="sessions" :caption="'Sessions — '.$tab->label()" :rows="$sessions" search="Titre ou ville"
        empty="Aucune session dans cet onglet." :columns="['title' => 'Session', 'dates' => 'Dates', 'state' => 'État', 'seats' => 'Places occupées', 'pending' => 'En attente', 'fee' => 'Tarif']">
        @foreach ($sessions as $session)
            <tr>
                <th scope="row" class="min-w-56">
                    <a class="link link-primary break-words" href="{{ route('admin.seminars.show', $session) }}">{{ $session->title_fr }}</a>
                    <span class="block text-sm font-normal text-base-content/70">{{ $session->kind->label() }} · {{ $session->city }}</span>
                </th>
                <td class="whitespace-nowrap tabular-nums">
                    {{ DisplayDate::format($session->starts_at, 'DD/MM/YYYY HH:mm') ?? '—' }}
                    @if ($session->ends_at)<span class="block text-sm text-base-content/70">au {{ DisplayDate::format($session->ends_at, 'DD/MM/YYYY HH:mm') }}</span>@endif
                </td>
                <td><x-admin.status-badge :status="SeminarSessionState::of($session)" /></td>
                <td class="whitespace-nowrap tabular-nums">
                    {{ $session->active_registrations_count }}{{ $session->capacity !== null ? ' / '.$session->capacity : '' }}
                    @if ($session->capacity === null)<span class="block text-sm text-base-content/70">places non comptées</span>@endif
                </td>
                <td>
                    @if ($session->pending_registrations_count > 0)
                        <span class="badge badge-warning tabular-nums">{{ $session->pending_registrations_count }}</span>
                    @else
                        <span class="text-base-content/60">0</span>
                    @endif
                </td>
                <td class="whitespace-nowrap">{{ $session->fee_xof === null ? '[à fournir]' : Money::xof($session->fee_xof) }}</td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
