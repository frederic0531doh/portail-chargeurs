@extends('layouts.admin', ['title' => $dut->reference, 'breadcrumbs' => [['label' => 'DUT', 'url' => route('admin.dut.index')], ['label' => $dut->reference]]])

@php
    use App\Enums\ActivityChannel;
    use App\Enums\DutStatus;
    use App\Support\Admin\DutEvent;
    use App\Support\Admin\DutRegister;
    use App\Support\DisplayDate;
    use Illuminate\Support\Str;

    $status = $dut->status;
    $missing = 'Non renseigné';
    $date = fn ($at) => DisplayDate::format($at, 'DD/MM/YYYY HH:mm');
    $weight = (float) $dut->weight_kg;
    $sections = [
        'Transport' => [
            'carrier_name' => $dut->carrier_name,
            'tractor_plate' => $dut->tractor_plate,
            'trailer_plate' => $dut->trailer_plate,
        ],
        'Chauffeur' => [
            'driver_name' => $dut->driver_name,
            'driver_phone' => $dut->driver_phone,
            'driver_license' => $dut->driver_license,
        ],
        'Trajet' => [
            'origin' => $dut->origin,
            'destination' => $dut->destination,
        ],
        'Marchandise' => [
            'goods_description' => $dut->goods_description,
            'weight_kg' => $dut->weight_kg === null ? null : number_format($weight, fmod($weight, 1) == 0 ? 0 : 2, ',', "\u{202F}").' kg',
        ],
    ];
    $dates = array_filter([
        'Émis le' => $date($dut->issued_at) ?? 'Date inconnue',
        'Départ prévu' => DutRegister::departure($dut) ?? $missing,
        'Départ enregistré le' => $date($departed?->created_at),
        'Arrivée enregistrée le' => $date($dut->arrived_at),
        'Annulé le' => $date($cancelled?->created_at),
    ]);
@endphp

@section('content')
    <x-admin.record-layout eyebrow="Document Unique des Transports" :title="$dut->reference" :status="$status"
        :back="route('admin.dut.index')" back-label="Retour à la liste" aside-label="Document et annulation">

        @if ($status === DutStatus::Cancelled)
            <div class="alert alert-warning items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">{{ $dut->cancellation_reason === null ? 'DUT annulé par le chargeur' : 'DUT annulé par l’OIC, à la demande du chargeur' }}</p>
                    @if ($dut->cancellation_reason !== null)
                        <p class="break-words whitespace-pre-line">Motif : {{ $dut->cancellation_reason }}</p>
                    @endif
                </div>
            </div>
        @endif

        <x-admin.panel title="Document">
            @foreach ($sections as $title => $fields)
                <h3 class="font-semibold">{{ $title }}</h3>
                <dl class="grid gap-3 sm:grid-cols-2">
                    @foreach ($fields as $field => $value)
                        <div class="min-w-0 break-words">
                            <dt class="text-sm text-base-content/70">{{ Str::ucfirst(__('validation.attributes.'.$field)) }}</dt>
                            <dd>{{ $value ?? $missing }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endforeach
            <h3 class="font-semibold">Dates</h3>
            <dl class="grid gap-3 sm:grid-cols-2">
                @foreach ($dates as $label => $value)
                    <div><dt class="text-sm text-base-content/70">{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Structure et dossiers liés">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0 break-words">
                    <dt class="text-sm text-base-content/70">Raison sociale</dt>
                    <dd>
                        @can('admin.organizations')
                            <a class="link link-primary" href="{{ route('admin.organizations.show', $dut->organization) }}">{{ $dut->organization->legal_name }}</a>
                        @else
                            {{ $dut->organization->legal_name }}
                        @endcan
                    </dd>
                </div>
                <div><dt class="text-sm text-base-content/70">Statut du compte</dt><dd><x-admin.status-badge :status="$dut->organization->verification_status" /></dd></div>
                <div><dt class="text-sm text-base-content/70">Compte contribuable (NCC)</dt><dd>{{ $dut->organization->ncc }}</dd></div>
                <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">DUT préparé par</dt><dd>{{ $dut->creator?->name ?? 'Compte supprimé' }}</dd></div>
                @foreach (['BSC associé' => $dut->bscRequest, 'Convoi' => $dut->convoy] as $label => $linked)
                    <div>
                        <dt class="text-sm text-base-content/70">{{ $label }}</dt>
                        <dd class="flex flex-wrap items-center gap-2">
                            @if ($linked)
                                @can('view', $linked)<x-admin.record-link :record="$linked" />@else{{ $linked->reference }}@endcan
                                <x-admin.status-badge :status="$linked->currentStatus()" />
                            @else
                                Aucun
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </x-admin.panel>

        <x-admin.status-timeline :record="$dut" title="Historique des statuts" />

        <x-admin.panel title="Journal">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ DutEvent::from($event->action)->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ $date($event->created_at) }}</time>
                            </div>
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? ($event->channel === ActivityChannel::System ? 'le système' : 'un compte supprimé') }} — {{ $event->channel->label() }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.panel title="QR code">
                @if ($qrCode)
                    <img src="{{ $qrCode }}" width="200" height="200" class="self-center rounded-box bg-white" alt="QR code de vérification du DUT {{ $dut->reference }}">
                    <p>{{ $isValid ? 'Lors d’un contrôle, ce code indique que le document est valable.' : 'Lors d’un contrôle, ce code indique que le document n’est pas valable.' }}</p>
                    <a class="link link-primary inline-flex items-center gap-1 self-start" href="{{ $dut->verificationUrl() }}" target="_blank" rel="noopener noreferrer">Voir la page de vérification<x-admin.icon name="external" class="size-4" /><span class="sr-only">(nouvel onglet)</span></a>
                @else
                    <p class="text-base-content/70">Aucun QR code enregistré pour ce DUT.</p>
                @endif
            </x-admin.panel>

            <x-admin.panel title="Document PDF">
                @if ($hasPdf)
                    <a class="btn btn-outline btn-primary" href="{{ route('admin.dut.document', $dut) }}"><x-admin.icon name="download" class="size-4" />Télécharger le DUT</a>
                @elseif ($dut->hasPdf())
                    <p>{{ $pdfFailed ? 'La préparation a échoué.' : 'Pas encore disponible : sa préparation est automatique.' }}</p>
                    <div class="flex flex-col gap-2"><x-admin.action-buttons :actions="$pdfActions" /></div>
                @else
                    <p class="text-base-content/70">Le document n’est plus fourni après une annulation.</p>
                @endif
            </x-admin.panel>

            <x-admin.action-panel :actions="$actions" title="Annulation" :empty="match ($status) {
                DutStatus::InTransit => 'Le camion est parti : ce DUT ne peut plus être annulé.',
                DutStatus::Delivered => 'Le transport est terminé : ce DUT ne peut plus être annulé.',
                DutStatus::Cancelled => 'Ce DUT est annulé. L’annulation est définitive.',
                default => null,
            }" />
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
