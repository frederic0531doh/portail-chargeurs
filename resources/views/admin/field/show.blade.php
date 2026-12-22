@extends('layouts.admin', ['title' => $field->reference, 'breadcrumbs' => [['label' => $module->label(), 'url' => $module->url()], ['label' => $field->reference]]])

@php
    use App\Enums\ActivityChannel;
    use App\Enums\EscortMissionStatus;
    use App\Enums\FieldRequestStatus;
    use App\Enums\FieldRequestType;
    use App\Enums\WarehouseDuration;
    use App\Models\FieldRequest;
    use App\Support\Admin\FieldEvent;
    use App\Support\Admin\FieldQueue;
    use App\Support\DisplayDate;
    use App\Support\Money;

    $status = $field->status;
    $missing = 'Non renseigné';
    $date = fn ($at) => DisplayDate::format($at, 'DD/MM/YYYY HH:mm');
    $details = $field->details ?? [];
    $value = fn (string $key) => match (true) {
        $key === 'parking_uuid' => $parking?->name,
        ! isset($details[$key]) => null,
        $key === 'plates' => implode(', ', (array) $details[$key]) ?: null,
        $key === 'duration' => WarehouseDuration::tryFrom((string) $details[$key])?->label(),
        $key === 'weight_t' => FieldQueue::measure($details[$key], 't'),
        $key === 'volume_m3' => FieldQueue::measure($details[$key], 'm³'),
        default => (string) $details[$key],
    };
    $isOpen = in_array($status, FieldRequest::OPEN, true);
    $confirmed = $status === FieldRequestStatus::Confirmed;
    $mission = $field->escortMission;
    $links = array_filter([
        'BSC associé' => $field->bscRequest,
        'DUT associé' => $field->dutDocument,
        'Convoi' => $field->convoy,
    ]);
    $linkModules = ['BSC associé' => 'admin.bsc', 'DUT associé' => 'admin.dut', 'Convoi' => 'admin.convoys'];
@endphp

@section('content')
    @include('admin.field.partials.nav', ['type' => $type])

    <x-admin.record-layout :eyebrow="$type->label()" :title="$field->reference" :status="$status"
        :since="in_array($status, FieldQueue::TO_INSTRUCT, true) ? $field->sent_at : null"
        :back="$module->url()" back-label="Retour à la file" :next="$next">

        @if ($status === FieldRequestStatus::Rejected)
            <div class="alert alert-warning items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">Demande refusée{{ $field->statusHistories->isNotEmpty() ? ' le '.$date($field->statusHistories->first()->created_at) : '' }}</p>
                    <p class="break-words whitespace-pre-line">Motif : {{ $field->rejection_reason ?? 'non enregistré' }}</p>
                </div>
            </div>
        @elseif ($status === FieldRequestStatus::Cancelled)
            <div class="alert border-base-300 bg-base-100" role="note"><span>Le chargeur a annulé cette demande.</span></div>
        @endif

        <x-admin.panel title="Demande">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div>
                    <dt class="text-sm text-base-content/70">{{ __("portail.field.labels.{$type->value}.requested_for") }}</dt>
                    <dd>{{ $date($field->requested_for) ?? $missing }}</dd>
                </div>
                @foreach ($labels as $key => $label)
                    <div class="min-w-0 break-words">
                        <dt class="text-sm text-base-content/70">{{ $label }}</dt>
                        <dd>
                            @if ($key === 'parking_uuid' && $parking)
                                <a class="link link-primary" href="{{ route('admin.parking.sites.show', $parking) }}">{{ $parking->name }}</a>
                                @if ($parking->trashed())<span class="text-sm text-base-content/70">(parc supprimé)</span>@endif
                            @else
                                {{ $value($key) ?? $missing }}
                            @endif
                        </dd>
                    </div>
                @endforeach
                @foreach ($links as $label => $record)
                    <div class="min-w-0 break-words">
                        <dt class="text-sm text-base-content/70">{{ $label }}</dt>
                        <dd>
                            @can($linkModules[$label])
                                <x-admin.record-link :record="$record" />
                            @else
                                {{ $record->reference }}
                            @endcan
                        </dd>
                    </div>
                @endforeach
                <div><dt class="text-sm text-base-content/70">Envoyée le</dt><dd>{{ $date($field->sent_at) }}</dd></div>
                @if ($field->confirmed_at)
                    <div><dt class="text-sm text-base-content/70">Confirmée le</dt><dd>{{ $date($field->confirmed_at) }}</dd></div>
                @endif
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Structure">
            @unless ($field->organization->isVerified())
                <div class="alert alert-warning" role="note"><span class="font-medium">Cette structure n’est pas vérifiée actuellement. Contrôlez sa situation avant de décider.</span></div>
            @endunless
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0 break-words">
                    <dt class="text-sm text-base-content/70">Raison sociale</dt>
                    <dd>
                        @can('admin.organizations')
                            <a class="link link-primary" href="{{ route('admin.organizations.show', $field->organization) }}">{{ $field->organization->legal_name }}</a>
                        @else
                            {{ $field->organization->legal_name }}
                        @endcan
                    </dd>
                </div>
                <div><dt class="text-sm text-base-content/70">Statut du compte</dt><dd><x-admin.status-badge :status="$field->organization->verification_status" /></dd></div>
                <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Demande préparée par</dt><dd>{{ $field->creator?->name ?? 'Compte supprimé' }}</dd></div>
            </dl>
        </x-admin.panel>

        @if ($type === FieldRequestType::Parking)
            <x-admin.panel title="Entrées et sorties du parc" id="passages">
                @if ($field->parkingStays->isEmpty())
                    <p class="text-base-content/70">Aucun camion de cette réservation n’est encore entré.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="table table-zebra">
                            <caption class="sr-only">Passages de cette réservation</caption>
                            <thead><tr><th scope="col">Immatriculation</th><th scope="col">Parc</th><th scope="col">Entrée</th><th scope="col">Sortie</th><th scope="col" class="w-px">Action</th></tr></thead>
                            <tbody>
                                @foreach ($field->parkingStays as $stay)
                                    <tr>
                                        <th scope="row" class="whitespace-nowrap">{{ $stay->plate }}</th>
                                        <td>{{ $stay->parking?->name ?? '—' }}</td>
                                        <td class="whitespace-nowrap">{{ $date($stay->checked_in_at) }}<span class="block text-sm text-base-content/70">{{ $stay->agent?->name }}</span></td>
                                        <td class="whitespace-nowrap">@if ($stay->isOpen())<span class="badge badge-info">Dans le parc</span>@else{{ $date($stay->checked_out_at) }}<span class="block text-sm text-base-content/70">{{ $stay->checkedOutBy?->name }}</span>@endif</td>
                                        <td>
                                            @if ($stay->isOpen())
                                                @can('checkOut', $stay)
                                                    <form method="post" action="{{ route('admin.parking.stays.check-out', $stay) }}" data-once>
                                                        @csrf
                                                        <input type="hidden" name="return" value="demande">
                                                        <button class="btn btn-sm btn-primary">Sortie<span class="sr-only"> du camion {{ $stay->plate }}</span></button>
                                                    </form>
                                                @endcan
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if ($confirmed && $parking && ! $parking->trashed())
                    @can('checkIn', $parking)
                        @php($plates = (array) ($details['plates'] ?? []))
                        <form method="post" action="{{ route('admin.parking.sites.check-in', $parking) }}" class="flex flex-wrap items-end gap-3 border-t border-base-300 pt-4" data-once>
                            @csrf
                            <input type="hidden" name="field_request" value="{{ $field->uuid }}">
                            <input type="hidden" name="return" value="demande">
                            <x-admin.form-field name="plate" label="Immatriculation du camion qui entre" bag="checkin" required maxlength="20" autocomplete="off" list="plaques-reservees" class="uppercase" />
                            @if ($plates)
                                <datalist id="plaques-reservees">@foreach ($plates as $plate)<option value="{{ $plate }}"></option>@endforeach</datalist>
                            @endif
                            <button class="btn btn-accent font-bold">Enregistrer l’entrée</button>
                        </form>
                        @if ($errors->checkin->has('field_request'))<p class="text-error">{{ $errors->checkin->first('field_request') }}</p>@endif
                    @endcan
                @elseif ($status === FieldRequestStatus::InReview || $status === FieldRequestStatus::Submitted)
                    <p class="text-sm text-base-content/70">Les entrées s’enregistrent une fois la réservation confirmée. Un camion sans réservation entre depuis la page du parc.</p>
                @endif
            </x-admin.panel>
        @endif

        @if ($type === FieldRequestType::BondedWarehouse)
            <x-admin.panel title="Lots en entrepôt" id="lots">
                @if ($field->warehouseLots->isEmpty())
                    <p class="text-base-content/70">Aucun lot enregistré.</p>
                @else
                    <ul class="divide-y divide-base-300">
                        @foreach ($field->warehouseLots as $lot)
                            <li class="flex flex-col gap-2 py-3 first:pt-0 last:pb-0">
                                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                                    <strong class="break-words">{{ $lot->description }}</strong>
                                    @if ($lot->isReleased())
                                        <span class="badge badge-success">Sorti le {{ DisplayDate::format($lot->released_at, 'DD/MM/YYYY') }}</span>
                                    @else
                                        <span class="badge badge-info">En stock</span>
                                    @endif
                                </div>
                                <p class="text-sm">
                                    Entré le {{ $date($lot->entered_at) }}
                                    · Poids : {{ FieldQueue::measure($lot->releasedTotal('weight_t'), 't') }} sorties sur {{ FieldQueue::measure($lot->weight_t, 't') ?? 'inconnu' }}
                                    · Volume : {{ FieldQueue::measure($lot->releasedTotal('volume_m3'), 'm³') }} sortis sur {{ FieldQueue::measure($lot->volume_m3, 'm³') ?? 'inconnu' }}
                                </p>
                                @if ($lot->release_batches)
                                    <ol class="list-inside list-decimal text-sm text-base-content/80">
                                        @foreach ($lot->release_batches as $batch)
                                            <li>
                                                {{ DisplayDate::format(\Illuminate\Support\Carbon::parse($batch['released_at']), 'DD/MM/YYYY HH:mm') }}
                                                — {{ FieldQueue::measure($batch['weight_t'] ?? null, 't') ?? 'poids non indiqué' }}, {{ FieldQueue::measure($batch['volume_m3'] ?? null, 'm³') ?? 'volume non indiqué' }}
                                                @if ($batch['reference'] ?? null) — déclaration {{ $batch['reference'] }} @endif
                                            </li>
                                        @endforeach
                                    </ol>
                                @endif
                                @if (isset($lotActions[$lot->uuid]))
                                    <div class="flex flex-wrap gap-2"><x-admin.action-buttons :actions="[$lotActions[$lot->uuid]]" size="sm" /></div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($confirmed)
                    @can('manageLots', $field)
                        <form method="post" action="{{ route('admin.field.lots.store', $field) }}" class="flex flex-col gap-4 border-t border-base-300 pt-4" data-once>
                            @csrf
                            <h3 class="font-semibold">Enregistrer l’entrée d’un lot</h3>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-admin.form-field name="description" label="Désignation du lot" bag="lot" required maxlength="255" />
                                <x-admin.form-field name="entered_at" type="datetime-local" label="Entré le" bag="lot" hint="Vide : maintenant." />
                                <x-admin.form-field name="weight_t" label="Poids (t)" bag="lot" inputmode="decimal" hint="Facultatif, par exemple 12,5." />
                                <x-admin.form-field name="volume_m3" label="Volume (m³)" bag="lot" inputmode="decimal" hint="Facultatif." />
                            </div>
                            <div><button class="btn btn-accent font-bold">Enregistrer le lot</button></div>
                        </form>
                    @endcan
                @endif
            </x-admin.panel>
        @endif

        @if ($type === FieldRequestType::Transit)
            <x-admin.panel title="Transfert">
                <p class="text-base-content/70">Confirmer la demande vaut planification du transfert. Aucune donnée de transfert (horaire, moyen, entrepôt d’arrivée confirmé) n’est encore prévue : [à fournir] par l’OIC.</p>
            </x-admin.panel>
        @endif

        @if ($type === FieldRequestType::Escort)
            <x-admin.panel title="Mission d’escorte" id="mission">
                @if ($mission === null)
                    <p class="text-base-content/70">La mission est créée à la confirmation de la demande.</p>
                @else
                    <dl class="grid gap-3 sm:grid-cols-2">
                        <div><dt class="text-sm text-base-content/70">Statut de la mission</dt><dd><x-admin.status-badge :status="$mission->status" /></dd></div>
                        <div><dt class="text-sm text-base-content/70">Départ</dt><dd>{{ $date($mission->departure_at) ?? $missing }}</dd></div>
                        <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Équipe</dt><dd>{{ $mission->team_label ?? 'Pas encore affectée' }}</dd></div>
                        <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Trajet</dt><dd>{{ $mission->route ? implode(' → ', $mission->route) : $missing }}</dd></div>
                        @if ($field->convoy)
                            <div><dt class="text-sm text-base-content/70">Convoi escorté</dt><dd>@can('admin.convoys')<x-admin.record-link :record="$field->convoy" />@else{{ $field->convoy->reference }}@endcan{{ $field->convoy->escorted ? '' : ' (escorte non inscrite sur le convoi)' }}</dd></div>
                        @endif
                    </dl>
                    @if ($mission->report)
                        <div><h3 class="font-semibold">Rapport de mission</h3><p class="break-words whitespace-pre-line">{{ $mission->report }}</p></div>
                    @endif
                    @if ($confirmed && in_array($mission->status, [EscortMissionStatus::Planned, EscortMissionStatus::InProgress], true))
                        @can('manageMission', $field)
                            @php($route = old('route', $mission->route ?? []))
                            <form method="post" action="{{ route('admin.field.mission.update', $field) }}" class="flex flex-col gap-4 border-t border-base-300 pt-4" data-once>
                                @csrf
                                @method('put')
                                <h3 class="font-semibold">Équipe, départ et trajet</h3>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <x-admin.form-field name="team_label" label="Équipe" bag="mission" :value="$mission->team_label" maxlength="255" />
                                    <x-admin.form-field name="departure_at" type="datetime-local" label="Départ" bag="mission"
                                        :value="$mission->departure_at?->clone()->tz(config('portail.timezone'))->format('Y-m-d\TH:i')" />
                                </div>
                                <x-admin.form-field name="route" type="textarea" label="Trajet" bag="mission" :value="is_array($route) ? implode(PHP_EOL, $route) : $route" hint="Une étape par ligne, du départ à l’arrivée." rows="3" />
                                <div><button class="btn btn-primary">Enregistrer la mission</button></div>
                            </form>
                        @endcan
                    @endif
                    @if ($missionActions)
                        <div class="flex flex-wrap gap-2"><x-admin.action-buttons :actions="$missionActions" /></div>
                    @endif
                @endif
            </x-admin.panel>
        @endif

        <x-admin.panel title="Frais et paiement">
            <p class="text-lg font-semibold">
                {{ match (true) {
                    $field->amount_xof > 0 => Money::xof((int) $field->amount_xof),
                    $field->confirmed_at !== null => 'Aucun montant à payer en ligne',
                    default => 'Fixés à la confirmation (tarifs [à fournir])',
                } }}
            </p>
            @if ($field->payments->isNotEmpty())
                <ul class="divide-y divide-base-300">
                    @foreach ($field->payments as $payment)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0">
                            <div>
                                <p class="font-medium">{{ Money::xof($payment->amount_xof) }}</p>
                                <p class="text-sm text-base-content/70">Commencé le {{ $date($payment->created_at) }}{{ $payment->paid_at ? ', payé le '.$date($payment->paid_at) : '' }}</p>
                            </div>
                            <x-admin.status-badge :status="$payment->status" />
                        </li>
                    @endforeach
                </ul>
            @elseif ($field->amountDue() !== null)
                <p class="text-base-content/70">Le chargeur n’a pas encore commencé son paiement. Le statut de la demande n’en dépend pas.</p>
            @endif
        </x-admin.panel>

        <x-admin.status-timeline :record="$field" title="Historique des statuts" />

        <x-admin.panel title="Journal">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        @php($kind = FieldEvent::from($event->action))
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ $kind->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ $date($event->created_at) }}</time>
                            </div>
                            @foreach ($kind->details($event->changes, $agentNames, $eventSubjects[$event->id] ?? null) as $detail)
                                <p class="break-words">{{ $detail }}</p>
                            @endforeach
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? ($event->channel === ActivityChannel::System ? 'le système' : 'un compte supprimé') }} — {{ $event->channel->label() }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
            @if ($events->hasPages())
                <x-admin.pagination :paginator="$events" />
            @endif
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.panel title="Agent instructeur">
                @if ($colleague && $isOpen)
                    <div class="alert alert-warning" role="note"><span class="font-medium">Demande confiée à {{ $colleague->name }}{{ $colleague->is_active ? '' : ', dont le compte est désactivé' }}. Vous pouvez décider à sa place.</span></div>
                @else
                    <p>{{ match (true) { $colleague !== null => $colleague->name, $field->assignee !== null => 'Vous', default => 'Aucun agent pour le moment.' } }}</p>
                @endif
                @if ($assignment)
                    <div class="flex flex-col gap-2"><x-admin.action-buttons :actions="$assignment" /></div>
                @endif
            </x-admin.panel>
            @if ($blocker)
                <div class="alert alert-warning" role="note"><span class="font-medium">{{ $blocker }}</span></div>
            @endif
            <x-admin.action-panel :actions="$actions" title="Décision" :empty="match ($status) {
                FieldRequestStatus::Confirmed => $blocker ? 'Aucune autre décision pour le moment.' : null,
                FieldRequestStatus::Done => 'La demande est réalisée : il n’y a plus de décision à prendre.',
                FieldRequestStatus::Rejected => 'La demande est refusée : cette décision est définitive.',
                FieldRequestStatus::Cancelled => 'Le chargeur a annulé cette demande.',
                default => null,
            }" />
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
