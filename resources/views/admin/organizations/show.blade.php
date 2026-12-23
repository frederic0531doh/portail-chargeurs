@extends('layouts.admin', ['title' => $organization->legal_name, 'breadcrumbs' => [['label' => 'Comptes et structures', 'url' => route('admin.organizations.index')], ['label' => $organization->legal_name]]])

@php
    use App\Enums\VerificationStatus;
    use App\Support\Admin\OrganizationEvent;
    use App\Support\DisplayDate;

    $status = $organization->verification_status;
    $last = $organization->statusHistories->first();
    $missing = 'Non renseigné';
    $identity = [
        'legal_name' => ['Raison sociale', $organization->legal_name],
        'profile' => ['Profil', $organization->profile->label()],
        'ncc' => ['Compte contribuable (NCC)', $organization->ncc],
        'rccm' => ['RCCM', $organization->rccm ?? $missing],
        'phone' => ['Téléphone', $organization->phone ?? $missing],
        'email' => ['E-mail', $organization->email ?? $missing],
        'address' => ['Adresse', $organization->address ?? $missing],
        'city' => ['Ville', $organization->city ?? $missing],
    ];
@endphp

@section('content')
    <x-admin.record-layout eyebrow="Structure" :title="$organization->legal_name" :status="$status" :since="$status === VerificationStatus::Pending ? $organization->waiting_since : null"
        :back="route('admin.organizations.index')" back-label="Retour aux structures" aside-label="Décision sur la structure" :next="$next">

        @if ($reopening)
            <div class="alert alert-warning items-start" role="note">
                <div>
                    <p class="font-semibold">Structure déjà vérifiée, revenue en vérification le {{ DisplayDate::format($reopening->at, 'DD/MM/YYYY HH:mm') }}</p>
                    <p>{{ $reopening->fields ? 'Modifié par le chargeur : '.OrganizationEvent::fieldNames($reopening->fields).'.' : 'Une information contrôlée a été modifiée.' }}</p>
                    <p>Les pièces déjà acceptées sont de nouveau à contrôler : la vérification reste bloquée jusqu’à leur relecture.</p>
                </div>
            </div>
        @elseif ($status === VerificationStatus::Pending && $last?->from === VerificationStatus::Rejected->value)
            @php($refusal = $organization->statusHistories->firstWhere('to', VerificationStatus::Rejected->value))
            <div class="alert border-base-300 bg-base-100 items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">Corrigée et renvoyée par le chargeur après un refus</p>
                    @if ($refusal?->comment)<p class="break-words whitespace-pre-line">Motif du refus : {{ $refusal->comment }}</p>@endif
                </div>
            </div>
        @elseif (in_array($status, [VerificationStatus::Rejected, VerificationStatus::Suspended], true) && $last?->comment)
            <div class="alert alert-warning items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">Structure {{ $status === VerificationStatus::Rejected ? 'refusée' : 'suspendue' }} le {{ DisplayDate::format($last->created_at, 'DD/MM/YYYY HH:mm') }}</p>
                    <p class="break-words whitespace-pre-line">Motif : {{ $last->comment }}</p>
                </div>
            </div>
        @endif

        <x-admin.panel title="Identité">
            <dl class="grid gap-3 sm:grid-cols-2">
                @foreach ($identity as $field => [$label, $value])
                    <div class="min-w-0 break-words">
                        <dt class="text-sm text-base-content/70">{{ $label }}</dt>
                        <dd>{{ $value }} @if ($reopening?->changed($field))<span class="badge badge-sm badge-warning font-semibold">Modifié</span>@endif</dd>
                    </div>
                @endforeach
                <div><dt class="text-sm text-base-content/70">Inscrite le</dt><dd>{{ DisplayDate::format($organization->created_at, 'DD/MM/YYYY HH:mm') }}</dd></div>
                @if ($organization->verified_at)
                    <div><dt class="text-sm text-base-content/70">Vérifiée le</dt><dd>{{ DisplayDate::format($organization->verified_at, 'DD/MM/YYYY HH:mm') }}@if ($organization->verifier) par {{ $organization->verifier->name }}@endif</dd></div>
                @endif
            </dl>
        </x-admin.panel>

        <x-admin.document-viewer :attachments="$attachments">
            @if ($organization->isVerified() && $toReview)
                <div class="alert alert-warning" role="note">
                    <span class="font-medium">{{ $toReview === 1 ? '1 pièce ajoutée' : $toReview.' pièces ajoutées' }} à contrôler. La structure est déjà vérifiée et le reste pendant ce contrôle.</span>
                </div>
            @elseif ($attachments && in_array($status, [VerificationStatus::Rejected, VerificationStatus::Suspended], true))
                <p class="text-sm text-base-content/70">Les pièces ne se contrôlent pas tant que la structure est {{ $status === VerificationStatus::Rejected ? 'refusée' : 'suspendue' }}.</p>
            @endif
        </x-admin.document-viewer>

        <x-admin.panel title="Membres">
            @if ($members->isEmpty())
                <p class="text-base-content/70">Aucun membre.</p>
            @else
                <ul class="divide-y divide-base-300">
                    @foreach ($members as $member)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0 break-words">
                                <p class="font-medium">{{ $member->name }}</p>
                                <p class="text-sm text-base-content/70">{{ $member->email }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @unless ($member->is_active)<span class="badge badge-sm">Compte désactivé</span>@endunless
                                @unless ($member->hasVerifiedEmail())<span class="badge badge-sm badge-warning">E-mail non vérifié</span>@endunless
                                <span>{{ $member->membership->role->label() }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($invitations->isNotEmpty())
                <h3 class="font-semibold">Invitations en attente</h3>
                <ul class="divide-y divide-base-300">
                    @foreach ($invitations as $invitation)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0 break-words">
                                <p>{{ $invitation->email }}</p>
                                <p class="text-sm text-base-content/70">Expire le {{ DisplayDate::format($invitation->expires_at, 'DD/MM/YYYY HH:mm') }}</p>
                            </div>
                            <span>{{ $invitation->role->label() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.panel>

        <x-admin.panel title="Dossiers">
            <p class="text-sm text-base-content/70">Hors brouillons.</p>
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($files as $label => $count)
                    <div class="flex flex-col justify-between"><dt class="text-sm text-base-content/70">{{ $label }}</dt><dd class="text-2xl font-semibold tabular-nums">{{ number_format($count, 0, ',', "\u{202F}") }}</dd></div>
                @endforeach
            </dl>
        </x-admin.panel>

        <x-admin.status-timeline :record="$organization" title="Historique des statuts" />

        <x-admin.panel title="Journal">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        @php($type = OrganizationEvent::from($event->action))
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ $type->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ DisplayDate::format($event->created_at, 'DD/MM/YYYY HH:mm') }}</time>
                            </div>
                            @foreach ($type->details($event->changes, $memberNames, $kinds[$event->subject_id] ?? null) as $detail)
                                <p class="break-words">{{ $detail }}</p>
                            @endforeach
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? ($event->channel === \App\Enums\ActivityChannel::System ? 'le système' : 'un compte supprimé') }} — {{ $event->channel->label() }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
            @if ($events->hasPages())
                <x-admin.pagination :paginator="$events" />
            @endif
        </x-admin.panel>

        <x-slot:aside>
            @if ($blocker)
                <div class="alert alert-warning" role="note"><span class="font-medium">{{ $blocker }}</span></div>
            @elseif ($status === VerificationStatus::Pending && ! $attachments)
                <div class="alert alert-warning" role="note"><span class="font-medium">Aucune pièce n’est jointe à cette structure. Aucune n’est exigée aujourd’hui : la vérification reste possible, sous votre responsabilité.</span></div>
            @endif
            <x-admin.action-panel :actions="$actions" title="Décision" empty="Aucune décision possible : le chargeur doit d’abord corriger ses informations et renvoyer sa demande." />
            @can('admin.cards')
                <x-admin.panel title="Carte du chargeur">
                    @if ($card && ! $card->isRefused())
                        <p class="flex flex-wrap items-center gap-2"><x-admin.status-badge :status="$card->status" />{{ $card->number ? 'N° '.$card->number : 'Demande en cours' }}</p>
                        <a class="link link-primary" href="{{ route('admin.cards.show', $card) }}">Ouvrir la fiche de la carte</a>
                    @else
                        @if ($card)
                            <p class="text-sm">Dernière demande refusée. <a class="link link-primary" href="{{ route('admin.cards.show', $card) }}">Voir la carte</a></p>
                        @else
                            <p class="text-sm text-base-content/70">Aucune carte pour cette structure.</p>
                        @endif
                        @if ($counter)
                            <div class="flex flex-col gap-2"><x-admin.action-buttons :actions="[$counter]" /></div>
                        @elseif ($status !== VerificationStatus::Verified)
                            <p class="text-sm text-base-content/70">La carte au guichet s’émet une fois la structure vérifiée.</p>
                        @endif
                    @endif
                </x-admin.panel>
            @endcan
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
