@extends('layouts.admin', ['title' => $bsc->reference, 'breadcrumbs' => [['label' => 'BSC', 'url' => route('admin.bsc.index')], ['label' => $bsc->reference]]])

@php
    use App\Actions\Bsc\AssignBscRequest;
    use App\Enums\ActivityChannel;
    use App\Enums\BscFeeDecision;
    use App\Enums\BscStatus;
    use App\Enums\GuceStatus;
    use App\Support\Admin\BscEvent;
    use App\Support\DisplayDate;
    use App\Support\Money;
    use Illuminate\Support\Str;

    $status = $bsc->status;
    $missing = 'Non renseigné';
    $date = fn ($at) => DisplayDate::format($at, 'DD/MM/YYYY HH:mm');
    $number = fn ($value) => $value === null ? null : number_format((float) $value, fmod((float) $value, 1) == 0 ? 0 : 2, ',', "\u{202F}");
    $label = fn (string $field) => Str::ucfirst(__('validation.attributes.'.$field));
    $sections = [
        'Transport' => [
            'vessel_name' => $bsc->vessel_name,
            'voyage_number' => $bsc->voyage_number,
            'bill_of_lading' => $bsc->bill_of_lading,
            'eta' => $bsc->eta?->format('d/m/Y'),
            'port_of_loading' => $bsc->port_of_loading,
            'port_of_discharge' => $bsc->port_of_discharge,
            'shipper_name' => $bsc->shipper_name,
            'consignee_name' => $bsc->consignee_name,
        ],
        'Marchandise' => [
            'goods_description' => $bsc->goods_description,
            'hs_code' => $bsc->hs_code,
            'packaging' => $bsc->packaging?->label(),
            'containers_count' => $bsc->containers_count,
            'container_numbers' => $bsc->container_numbers ? implode(', ', $bsc->container_numbers) : null,
            'gross_weight_kg' => $bsc->gross_weight_kg === null ? null : $number($bsc->gross_weight_kg).' kg',
            'fob_value' => $bsc->fob_value === null ? null : trim($number($bsc->fob_value).' '.$bsc->currency),
        ],
    ];
    $isOpen = in_array($status, AssignBscRequest::OPEN, true);
@endphp

@section('content')
    <x-admin.record-layout eyebrow="Bordereau de Suivi de Cargaison" :title="$bsc->reference" :status="$status" :since="$isOpen ? $bsc->sent_at : null"
        :back="route('admin.bsc.index')" :next="$next">

        @if ($status === BscStatus::Incomplete || $status === BscStatus::Rejected)
            <div class="alert alert-warning items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">{{ $status === BscStatus::Incomplete ? 'Complément demandé au chargeur' : 'Demande refusée' }}{{ $bsc->statusHistories->isNotEmpty() ? ' le '.$date($bsc->statusHistories->first()->created_at) : '' }}</p>
                    <p class="break-words whitespace-pre-line">Motif : {{ ($status === BscStatus::Incomplete ? $bsc->complement_reason : $bsc->rejection_reason) ?? 'non enregistré' }}</p>
                </div>
            </div>
        @elseif ($complement)
            <div class="alert border-base-300 bg-base-100 items-start" role="note">
                <div class="min-w-0">
                    <p class="font-semibold">Renvoyé par le chargeur après une demande de complément du {{ $date($complement['at']) }}</p>
                    @if ($complement['reason'])<p class="break-words whitespace-pre-line">Complément demandé : {{ $complement['reason'] }}</p>@endif
                    <p>{{ $complement['fields'] ? 'Informations modifiées : '.BscEvent::fieldNames($complement['fields']).'.' : 'Aucune information modifiée : contrôlez les pièces.' }}</p>
                </div>
            </div>
        @endif

        @if ($source)
            <div class="alert border-base-300 bg-base-100" role="note">
                <span>Demande refaite par le chargeur à partir du dossier refusé <x-admin.record-link :record="$source" />.</span>
            </div>
        @endif
        @if ($copies->isNotEmpty())
            <div class="alert border-base-300 bg-base-100" role="note">
                <span>{{ $copies->count() === 1 ? 'Nouvelle demande envoyée par le chargeur :' : 'Nouvelles demandes envoyées par le chargeur :' }}
                    @foreach ($copies as $copy)
                        <x-admin.record-link :record="$copy" /> ({{ Str::lower($copy->status->label()) }}){{ $loop->last ? '.' : ',' }}
                    @endforeach
                </span>
            </div>
        @endif

        <x-admin.panel title="Demande">
            @foreach ($sections as $title => $fields)
                <h3 class="font-semibold">{{ $title }}</h3>
                <dl class="grid gap-3 sm:grid-cols-2">
                    @foreach ($fields as $field => $value)
                        <div class="min-w-0 break-words">
                            <dt class="text-sm text-base-content/70">{{ $label($field) }}</dt>
                            <dd>{{ $value ?? $missing }} @if (in_array($field, $complement['fields'] ?? [], true))<span class="badge badge-sm badge-warning font-semibold">Modifié</span>@endif</dd>
                        </div>
                    @endforeach
                </dl>
            @endforeach
        </x-admin.panel>

        <x-admin.panel title="Structure">
            @unless ($bsc->organization->isVerified())
                <div class="alert alert-warning" role="note"><span class="font-medium">Cette structure n’est pas vérifiée actuellement. Contrôlez sa situation avant de décider.</span></div>
            @endunless
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0 break-words">
                    <dt class="text-sm text-base-content/70">Raison sociale</dt>
                    <dd>
                        @can('admin.organizations')
                            <a class="link link-primary" href="{{ route('admin.organizations.show', $bsc->organization) }}">{{ $bsc->organization->legal_name }}</a>
                        @else
                            {{ $bsc->organization->legal_name }}
                        @endcan
                    </dd>
                </div>
                <div><dt class="text-sm text-base-content/70">Statut du compte</dt><dd><x-admin.status-badge :status="$bsc->organization->verification_status" /></dd></div>
                <div><dt class="text-sm text-base-content/70">Compte contribuable (NCC)</dt><dd>{{ $bsc->organization->ncc }}</dd></div>
                <div><dt class="text-sm text-base-content/70">RCCM</dt><dd>{{ $bsc->organization->rccm ?? $missing }}</dd></div>
                <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Demande préparée par</dt><dd>{{ $bsc->creator?->name ?? 'Compte supprimé' }}</dd></div>
            </dl>
        </x-admin.panel>

        <x-admin.document-viewer :attachments="$attachments">
            @if ($status === BscStatus::Submitted)
                <p class="text-sm text-base-content/70">Prenez le dossier en charge pour contrôler ses pièces.</p>
            @endif
            @if ($unspecified && $isOpen)
                <p class="text-sm text-base-content/70">Exigences que l’OIC doit encore préciser, non contrôlées : {{ implode(', ', $unspecified) }}</p>
            @endif
        </x-admin.document-viewer>

        <x-admin.panel title="Frais et paiement">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div>
                    <dt class="text-sm text-base-content/70">Frais du dossier</dt>
                    <dd class="text-lg font-semibold">
                        {{ match ($bsc->fee_decision) {
                            BscFeeDecision::Charged => Money::xof((int) $bsc->amount_xof),
                            BscFeeDecision::Waived => 'Sans frais',
                            null => $isOpen ? 'Pas encore décidés' : 'Aucune décision enregistrée',
                        } }}
                    </dd>
                </div>
                @if ($bsc->fee_decision)
                    <div><dt class="text-sm text-base-content/70">Dernière décision</dt><dd>{{ $date($bsc->fee_decided_at) ?? 'Date inconnue' }}{{ $bsc->feeDecider ? ' par '.$bsc->feeDecider->name : '' }}</dd></div>
                @endif
            </dl>
            @if ($bsc->payments->isNotEmpty())
                <h3 class="font-semibold">Paiements</h3>
                <ul class="divide-y divide-base-300">
                    @foreach ($bsc->payments as $payment)
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0">
                            <div>
                                <p class="font-medium">{{ Money::xof($payment->amount_xof) }}</p>
                                <p class="text-sm text-base-content/70">Commencé le {{ $date($payment->created_at) }}{{ $payment->paid_at ? ', payé le '.$date($payment->paid_at) : '' }}</p>
                            </div>
                            <x-admin.status-badge :status="$payment->status" />
                        </li>
                    @endforeach
                </ul>
            @elseif ($status === BscStatus::AwaitingPayment)
                <p class="text-base-content/70">Le chargeur n’a pas encore commencé son paiement.</p>
            @endif
        </x-admin.panel>

        @if ($status === BscStatus::Validated)
            <x-admin.panel title="Document et GUCE">
                <dl class="grid gap-3 sm:grid-cols-2">
                    <div><dt class="text-sm text-base-content/70">Validé le</dt><dd>{{ $date($bsc->validated_at) ?? 'Date inconnue' }}{{ $bsc->validator ? ' par '.$bsc->validator->name : '' }}</dd></div>
                    <div>
                        <dt class="text-sm text-base-content/70">Document PDF</dt>
                        <dd>
                            @if ($hasPdf)
                                <a class="link link-primary inline-flex items-center gap-1" href="{{ route('admin.bsc.document', $bsc) }}"><x-admin.icon name="download" class="size-4" />Télécharger le BSC</a>
                            @else
                                {{ $pdfFailed ? 'La préparation a échoué.' : 'Pas encore disponible : sa préparation est automatique.' }}
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-base-content/70">Transmission au GUCE</dt>
                        <dd>@if ($bsc->guce_status)<x-admin.status-badge :status="$bsc->guce_status" class="h-auto whitespace-normal!" />@else Aucune transmission enregistrée @endif</dd>
                    </div>
                    @if ($bsc->guce_sent_at)
                        <div><dt class="text-sm text-base-content/70">Transmis le</dt><dd>{{ $date($bsc->guce_sent_at) }}</dd></div>
                    @endif
                    @if ($bsc->guce_reference)
                        <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Référence GUCE</dt><dd>{{ $bsc->guce_reference }}</dd></div>
                    @endif
                </dl>
                @if ($bsc->guce_status === GuceStatus::Failed)
                    <p>Le chargeur ne voit pas cet échec : il lit « {{ GuceStatus::Pending->label() }} ».</p>
                @endif
                @if ($delivery)
                    <div class="flex flex-wrap gap-2"><x-admin.action-buttons :actions="$delivery" /></div>
                @endif
            </x-admin.panel>
        @endif

        <x-admin.status-timeline :record="$bsc" title="Historique des statuts" />

        <x-admin.panel title="Journal">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        @php($type = BscEvent::from($event->action))
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ $type->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ $date($event->created_at) }}</time>
                            </div>
                            @foreach ($type->details($event->changes, $agentNames, $kinds[$event->subject_id] ?? null) as $detail)
                                <p class="break-words whitespace-pre-line">{{ $detail }}</p>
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
                    <div class="alert alert-warning" role="note"><span class="font-medium">Dossier confié à {{ $colleague->name }}{{ $colleague->is_active ? '' : ', dont le compte est désactivé' }}. Vous pouvez décider à sa place.</span></div>
                @else
                    <p>{{ match (true) { $colleague !== null => $colleague->name, $bsc->assignee !== null => 'Vous', default => 'Aucun agent pour le moment.' } }}</p>
                @endif
                @if ($assignment)
                    <div class="flex flex-col gap-2"><x-admin.action-buttons :actions="$assignment" /></div>
                @endif
            </x-admin.panel>
            @if ($blocker)
                <div class="alert alert-warning" role="note"><span class="font-medium">{{ $blocker }}</span></div>
            @endif
            <x-admin.action-panel :actions="$actions" title="Décision" :empty="match ($status) {
                BscStatus::Incomplete => 'Aucune décision possible : le chargeur doit d’abord compléter son dossier et le renvoyer.',
                BscStatus::Validated => 'Le BSC est validé : il n’y a plus de décision à prendre.',
                BscStatus::Rejected => 'La demande est refusée : cette décision est définitive.',
                BscStatus::Cancelled => 'Le chargeur a annulé cette demande.',
                default => null,
            }" />
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
