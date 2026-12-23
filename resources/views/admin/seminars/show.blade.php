@php
    use App\Enums\SeminarRegistrationStatus;
    use App\Support\Admin\RegistrationPaymentState;
    use App\Support\Admin\SeminarEvent;
    use App\Support\DisplayDate;
    use App\Support\Money;

    $date = fn ($value) => DisplayDate::format($value, 'DD/MM/YYYY HH:mm');
    $user = auth()->user();
    $canSeeOrganizations = $user->can('admin.organizations');
    $columns = [
        'reference' => 'Référence',
        'organization' => 'Structure',
        'participant' => 'Participant',
        'status' => 'Statut',
        'payment' => 'Paiement',
        'actions' => ['label' => 'Actions', 'class' => 'min-w-56'],
    ];
@endphp

@extends('layouts.admin', ['title' => $session->title_fr, 'breadcrumbs' => [['label' => 'Séminaires', 'url' => route('admin.seminars.index')], ['label' => $session->title_fr]]])

@section('content')
    <x-admin.record-layout eyebrow="Séminaires · {{ $session->kind->label() }}" :title="$session->title_fr" :status="$state"
        :back="route('admin.seminars.index')" back-label="Retour aux sessions" aside-label="Décisions sur la session">

        @if ($session->isCancelled())
            <div class="alert alert-error items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">Session annulée le {{ $date($session->cancelled_at) }}</p>
                    <p class="break-words whitespace-pre-line">Motif communiqué aux inscrits : {{ $session->cancellation_reason ?? 'non renseigné' }}</p>
                </div>
            </div>
        @endif

        <x-admin.panel>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">Session</h2>
                @if (! $session->isCancelled() && $user->can('update', $session))
                    <a class="btn btn-sm btn-outline btn-primary" href="{{ route('admin.seminars.edit', $session) }}"><x-admin.icon name="pencil" class="size-4" />Modifier la session</a>
                @endif
            </div>
            <dl class="grid gap-4 md:grid-cols-2">
                @foreach (['fr' => 'français', 'en' => 'anglais'] as $locale => $language)
                    <div class="min-w-0" lang="{{ $locale }}">
                        <dt class="text-sm text-base-content/70">Titre ({{ $language }})</dt>
                        <dd class="break-words font-semibold">
                            @if (filled($text = $session->getAttribute('title_'.$locale))){{ $text }}@else<span class="badge badge-warning badge-outline badge-sm">À fournir</span>@endif
                        </dd>
                    </div>
                @endforeach
                @foreach (['fr' => 'français', 'en' => 'anglais'] as $locale => $language)
                    <div class="min-w-0" lang="{{ $locale }}">
                        <dt class="text-sm text-base-content/70">Description ({{ $language }})</dt>
                        <dd class="break-words whitespace-pre-line">
                            @if (filled($text = $session->getAttribute('description_'.$locale))){{ $text }}@else<span class="badge badge-warning badge-outline badge-sm">À fournir</span>@endif
                        </dd>
                    </div>
                @endforeach
                <div><dt class="text-sm text-base-content/70">Ville</dt><dd>{{ $session->city }}</dd></div>
                <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Lieu</dt><dd>{{ $session->venue ?? '—' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Début</dt><dd class="tabular-nums">{{ $date($session->starts_at) ?? '—' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Fin</dt><dd class="tabular-nums">{{ $date($session->ends_at) ?? '—' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Places occupées</dt>
                    <dd class="tabular-nums">{{ $taken }}{{ $session->capacity !== null ? ' / '.$session->capacity : ' (places non comptées)' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Tarif</dt>
                    <dd>{{ $session->fee_xof === null ? '[à fournir] : rien n’est payé en ligne' : Money::xof($session->fee_xof).($session->fee() ? ', payé en ligne' : ' : rien n’est payé en ligne') }}</dd></div>
            </dl>
        </x-admin.panel>

        <section class="flex flex-col gap-4" aria-labelledby="inscriptions-titre" id="liste-inscriptions">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="inscriptions-titre" class="text-xl font-semibold">Inscriptions</h2>
                @can('export', $session)
                    <a class="btn btn-sm btn-outline" href="{{ route('admin.seminars.export', $session) }}"><x-admin.icon name="download" class="size-4" />Exporter en CSV</a>
                @endcan
            </div>

            <x-admin.queue-tabs :statuses="SeminarRegistrationStatus::cases()" :counts="$counts" :current="$status?->value" />

            @if ($canRecordAttendance)
                <p class="text-sm">Présence : cochez les participants confirmés présents, puis « Marquer présents ». Leur attestation est préparée ensuite.</p>
            @elseif (! $session->hasStarted() && ! $session->isCancelled())
                <p class="text-sm text-base-content/70">La présence se saisit une fois la session commencée.</p>
            @endif

            <x-admin.data-table id="inscriptions" caption="Inscriptions à la session" :rows="$registrations" :columns="$columns"
                :bulk-action="$canRecordAttendance ? route('admin.seminars.attendance', $session) : null"
                :empty="$status ? 'Aucune inscription avec ce statut.' : 'Aucune inscription à cette session.'">
                @if ($canRecordAttendance)
                    <x-slot:bulk>
                        <button class="btn btn-success">Marquer présents</button>
                    </x-slot:bulk>
                @endif
                @foreach ($registrations as $registration)
                    @php
                        $payment = RegistrationPaymentState::of($registration);
                        $refuseId = 'refuser-'.$registration->uuid;
                    @endphp
                    <tr>
                        @if ($canRecordAttendance)
                            <td class="w-px">
                                @if ($registration->status === SeminarRegistrationStatus::Confirmed)
                                    <label class="-m-2 flex cursor-pointer p-2">
                                        <input type="checkbox" class="checkbox" name="registrations[]" value="{{ $registration->uuid }}" form="inscriptions-bulk" data-select-row
                                            aria-label="Présent : {{ $registration->participant_name }}">
                                    </label>
                                @elseif ($registration->status === SeminarRegistrationStatus::Attended)
                                    <span class="sr-only">Déjà présent</span><x-admin.icon name="check" class="size-5 text-success" />
                                @endif
                            </td>
                        @endif
                        <th scope="row" class="whitespace-nowrap">{{ $registration->reference }}</th>
                        <td class="min-w-40 break-words">
                            @if ($registration->organization && $canSeeOrganizations)
                                <a class="link link-primary" href="{{ route('admin.organizations.show', $registration->organization) }}">{{ $registration->organization->legal_name }}</a>
                            @else
                                {{ $registration->organization?->legal_name ?? 'Structure supprimée' }}
                            @endif
                        </td>
                        <td class="min-w-40 break-words">
                            {{ $registration->participant_name }}
                            <span class="block text-sm text-base-content/70 break-all">{{ $registration->participant_email }}</span>
                            @if ($registration->participant_phone)<span class="block text-sm text-base-content/70">{{ $registration->participant_phone }}</span>@endif
                        </td>
                        <td>
                            <x-admin.status-badge :status="$registration->status" />
                            @if ($registration->status === SeminarRegistrationStatus::Cancelled && $registration->cancellation_reason)
                                <span class="mt-1 block max-w-56 text-sm break-words text-base-content/70">Motif : {{ $registration->cancellation_reason }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            <x-admin.status-badge :status="$payment" class="badge-sm" />
                            @if ($registration->amount_xof > 0)<span class="block text-sm tabular-nums">{{ Money::xof($registration->amount_xof) }}</span>@endif
                        </td>
                        <td>
                            <div class="flex flex-wrap gap-2">
                                @if ($registration->status === SeminarRegistrationStatus::Pending && $user->can('confirm', $registration))
                                    @if ($registration->amountDue() === null)
                                        <form method="post" action="{{ route('admin.seminars.registrations.confirm', [$session, $registration]) }}" data-once>
                                            @csrf
                                            <button class="btn btn-sm btn-success">Confirmer</button>
                                        </form>
                                    @else
                                        <span class="text-sm text-base-content/70">Confirmée par son paiement</span>
                                    @endif
                                @endif
                                @if (in_array($registration->status, [SeminarRegistrationStatus::Pending, SeminarRegistrationStatus::Confirmed], true) && $user->can('refuse', $registration))
                                    <button type="button" class="btn btn-sm btn-error btn-outline" data-dialog-open="{{ $refuseId }}" aria-haspopup="dialog">Refuser</button>
                                    <x-admin.confirm-modal :id="$refuseId" :title="'Refuser l’inscription '.$registration->reference.' ?'" style="error" submit="Refuser l’inscription" dismiss="Ne pas refuser"
                                        :action="route('admin.seminars.registrations.refuse', [$session, $registration])" :reason="true" reason-hint="lu par la structure et le participant" :reason-max="500"
                                        reason-help="Envoyé par e-mail, dans le portail et sur l’application. N’y mettez aucune note interne.">
                                        <p>{{ $registration->participant_name }} ({{ $registration->organization?->legal_name }}) : l’inscription est annulée et la place libérée.@if ($payment === RegistrationPaymentState::Paid) Elle est payée : le remboursement est [à fournir] par l’OIC.@endif</p>
                                    </x-admin.confirm-modal>
                                @endif
                                @if ($registration->status === SeminarRegistrationStatus::Attended)
                                    @if ($registration->hasCertificate())
                                        <a class="btn btn-sm btn-outline" href="{{ route('admin.seminars.registrations.certificate', [$session, $registration]) }}"><x-admin.icon name="download" class="size-4" />Attestation</a>
                                    @else
                                        <span class="text-sm text-base-content/70">Attestation en préparation</span>
                                    @endif
                                    @can('regenerateCertificate', $registration)
                                        <form method="post" action="{{ route('admin.seminars.registrations.certificate.regenerate', [$session, $registration]) }}" data-once>
                                            @csrf
                                            <button class="btn btn-sm btn-ghost">Régénérer l’attestation</button>
                                        </form>
                                    @endcan
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.data-table>
        </section>

        <x-admin.panel title="Journal de la session">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        @php($type = SeminarEvent::from($event->action))
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ $type->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ $date($event->created_at) }}</time>
                            </div>
                            @foreach ($type->details($event->changes) as $detail)
                                <p class="text-sm break-words">{{ $detail }}</p>
                            @endforeach
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? 'un compte supprimé' }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.action-panel :actions="$actions" title="Décisions"
                :empty="$session->isCancelled() ? 'Session annulée : plus aucune décision possible.' : 'Aucune décision possible pour cette session avec vos droits.'" />

            @if ($deletable)
                <x-admin.panel title="Brouillon">
                    <p class="text-sm text-base-content/70">Session jamais publiée et sans inscription : vous pouvez la supprimer si elle a été créée par erreur.</p>
                    <button type="button" class="btn btn-ghost text-error self-start" data-dialog-open="supprimer-session" aria-haspopup="dialog"><x-admin.icon name="trash" class="size-4" />Supprimer le brouillon</button>
                    <x-admin.confirm-modal id="supprimer-session" title="Supprimer « {{ $session->title_fr }} » ?" :action="route('admin.seminars.destroy', $session)" method="delete"
                        submit="Supprimer le brouillon" style="error" dismiss="Ne pas supprimer"
                        warning="La session disparaît de la liste des séminaires. Une session publiée ne se supprime pas : elle se retire du calendrier ou s’annule." />
                </x-admin.panel>
            @endif

            <x-admin.panel title="Inscriptions">
                <dl class="grid grid-cols-2 gap-3">
                    @foreach (SeminarRegistrationStatus::cases() as $case)
                        <div><dt class="text-sm text-base-content/70">{{ $case->label() }}</dt><dd class="text-lg font-semibold tabular-nums">{{ $counts[$case->value] ?? 0 }}</dd></div>
                    @endforeach
                </dl>
            </x-admin.panel>
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
