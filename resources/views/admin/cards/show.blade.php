@php
    use App\Enums\ShipperCardStatus;
    use App\Support\Admin\CardEvent;
    use App\Support\Admin\CardPaymentState;
    use App\Support\DisplayDate;
    use App\Support\Money;

    $organization = $card->organization;
    $name = $organization?->legal_name ?? 'Structure supprimée';
    $title = $card->number ? 'Carte n° '.$card->number : 'Carte de '.$name;
    $date = fn ($value, string $format = 'DD/MM/YYYY HH:mm') => DisplayDate::format($value, $format);
    $status = $card->status;
    $refusal = $status === ShipperCardStatus::Refused ? $card->statusHistories->firstWhere('to', ShipperCardStatus::Refused->value) : null;
    $suspension = $status === ShipperCardStatus::Suspended ? $card->statusHistories->firstWhere('to', ShipperCardStatus::Suspended->value) : null;
    $verificationUrl = $card->verificationUrl();
@endphp

@extends('layouts.admin', ['title' => $title, 'breadcrumbs' => [['label' => 'Cartes du chargeur', 'url' => route('admin.cards.index')], ['label' => $card->number ?? $name]]])

@section('content')
    <x-admin.record-layout eyebrow="Carte du chargeur" :title="$title" :status="$status" :since="$card->requested_at"
        :back="route('admin.cards.index')" back-label="Retour aux cartes" aside-label="Décision sur la carte" :next="$next">

        @if ($status === ShipperCardStatus::Suspended)
            <div class="alert alert-warning items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">Carte suspendue{{ $suspension ? ' le '.$date($suspension->created_at) : '' }}</p>
                    <p class="break-words whitespace-pre-line">Motif communiqué au chargeur : {{ $card->suspension_reason ?? 'non renseigné' }}</p>
                </div>
            </div>
        @endif

        @if ($status === ShipperCardStatus::Refused)
            <div class="alert alert-error items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">Demande refusée{{ $refusal ? ' le '.$date($refusal->created_at) : '' }}</p>
                    <p class="break-words whitespace-pre-line">Motif communiqué au chargeur : {{ $card->refusal_reason ?? 'non renseigné' }}</p>
                    <p class="text-sm">La structure peut faire une nouvelle demande ; l’OIC peut aussi lui émettre la carte au guichet.</p>
                </div>
            </div>
        @elseif ($card->isIssued() && filled($card->refusal_reason))
            <div class="alert items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">Dernier renouvellement demandé clos</p>
                    <p class="break-words whitespace-pre-line">Motif communiqué au chargeur : {{ $card->refusal_reason }}</p>
                </div>
            </div>
        @endif

        <x-admin.panel title="Carte">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-start">
                <dl class="grid flex-1 gap-3 sm:grid-cols-2">
                    <div class="min-w-0 break-words sm:col-span-2">
                        <dt class="text-sm text-base-content/70">Structure</dt>
                        <dd>
                            @if ($organization && auth()->user()->can('admin.organizations'))
                                <a class="link link-primary font-medium" href="{{ route('admin.organizations.show', $organization) }}">{{ $name }}</a>
                            @else
                                {{ $name }}
                            @endif
                            @if ($organization?->ncc)<span class="block text-sm text-base-content/70">NCC {{ $organization->ncc }}</span>@endif
                        </dd>
                    </div>
                    <div><dt class="text-sm text-base-content/70">Numéro</dt><dd class="font-medium">{{ $card->number ?? 'Attribué à l’émission' }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Statut</dt><dd><x-admin.status-badge :status="$status" /></dd></div>
                    <div><dt class="text-sm text-base-content/70">Émise le</dt><dd class="tabular-nums">{{ $date($card->issued_at, 'DD/MM/YYYY') ?? '—' }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Échéance</dt><dd class="tabular-nums">{{ $date($card->expires_at, 'DD/MM/YYYY') ?? '—' }}</dd></div>
                    @if ($card->expires_at)
                        <div><dt class="text-sm text-base-content/70">Jours restants</dt>
                            <dd @class(['tabular-nums', 'font-semibold text-error' => $card->daysLeft() < 0, 'font-semibold text-warning' => $card->daysLeft() >= 0 && $status === ShipperCardStatus::Expiring])>
                                @include('admin.cards.partials.days-left', ['days' => $card->daysLeft()])
                            </dd>
                        </div>
                    @endif
                    <div><dt class="text-sm text-base-content/70">Valable aujourd’hui</dt><dd>{{ $card->isValid() ? 'Oui' : 'Non' }}</dd></div>
                </dl>
                @if ($qrCode)
                    <figure class="flex shrink-0 flex-col items-center gap-2">
                        <img src="{{ $qrCode }}" alt="QR code de vérification de la carte" width="144" height="144" class="size-36 rounded-field border border-base-300 bg-white p-1">
                        <figcaption class="text-center text-sm text-base-content/70">QR code de vérification</figcaption>
                    </figure>
                @endif
            </div>
        </x-admin.panel>

        @if ($card->hasOpenRequest())
            <x-admin.panel title="{{ $card->isIssued() ? 'Renouvellement demandé' : 'Demande de carte' }}">
                <dl class="grid gap-3 sm:grid-cols-2">
                    <div><dt class="text-sm text-base-content/70">Demandée le</dt><dd class="tabular-nums">{{ $date($card->requested_at) }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Ancienneté</dt><dd><x-admin.age-badge :since="$card->requested_at" /></dd></div>
                    <div><dt class="text-sm text-base-content/70">Montant</dt><dd class="tabular-nums">{{ $card->amount_xof ? Money::xof($card->amount_xof) : 'Aucun : tarif [à fournir] au moment de la demande' }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Paiement</dt><dd>@if ($paymentState)<x-admin.status-badge :status="$paymentState" />@endif</dd></div>
                    @if ($payment)
                        <div><dt class="text-sm text-base-content/70">Dernier paiement</dt><dd><x-admin.status-badge :status="$payment->status" /> <span class="tabular-nums">{{ Money::xof((int) $payment->amount_xof) }}</span></dd></div>
                        <div><dt class="text-sm text-base-content/70">{{ $payment->paid_at ? 'Payé le' : 'Commencé le' }}</dt><dd class="tabular-nums">{{ $date($payment->paid_at ?? $payment->created_at) }}</dd></div>
                    @endif
                </dl>
                @if ($paymentState === CardPaymentState::Offline)
                    <p class="text-sm text-base-content/70">Rien n’est payé en ligne pour cette demande. Le règlement éventuel hors ligne est [à fournir] par l’OIC.</p>
                @endif
            </x-admin.panel>
        @endif

        <x-admin.status-timeline :record="$card" title="Historique des statuts" />

        <x-admin.panel title="Journal">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        @php($type = CardEvent::from($event->action))
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ $type->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ $date($event->created_at) }}</time>
                            </div>
                            @foreach ($type->details($event->changes) as $detail)
                                <p class="break-words">{{ $detail }}</p>
                            @endforeach
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? ($event->channel === \App\Enums\ActivityChannel::System ? 'le système' : 'un compte supprimé') }} — {{ $event->channel->label() }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-slot:aside>
            @if ($paymentState === CardPaymentState::Due)
                <div class="alert alert-warning" role="note">
                    <span class="font-medium">Paiement attendu : la structure doit régler {{ Money::xof((int) $card->amount_xof) }} en ligne avant que la carte soit {{ $card->isIssued() ? 'renouvelée' : 'émise' }}.</span>
                </div>
            @endif

            <x-admin.action-panel :actions="$actions" title="Décision" empty="Aucune décision possible pour cette carte avec vos droits." />

            <x-admin.panel title="Document et vérification">
                @if ($pdfReady)
                    <a class="btn btn-primary" href="{{ route('admin.cards.pdf', $card) }}"><x-admin.icon name="download" class="size-4" />Télécharger le PDF</a>
                @elseif ($card->hasDocument())
                    <p class="text-sm">PDF en préparation, ou préparation échouée. Rechargez la page dans un instant ; sinon, refaites-le.</p>
                @else
                    <p class="text-sm text-base-content/70">Le PDF n’est fourni que pour une carte active ou à renouveler.</p>
                @endif

                @if ($verificationUrl)
                    <a class="link link-primary inline-flex items-center gap-1 break-all" href="{{ $verificationUrl }}" target="_blank" rel="noopener">Page de vérification publique<span class="sr-only"> (nouvel onglet)</span></a>
                    <p class="text-sm text-base-content/70">Celle du QR code : numéro, structure, statut et dates, sans donnée personnelle.</p>
                @else
                    <p class="text-sm text-base-content/70">La page de vérification publique existe dès l’émission.</p>
                @endif
            </x-admin.panel>
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
