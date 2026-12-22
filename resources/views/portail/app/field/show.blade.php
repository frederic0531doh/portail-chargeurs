{{--
    Fiche d'une demande de terrain. Sans source dans la maquette : mêmes éléments que les fiches BSC et DUT
    (statut et suite, informations, frais, historique). Les boutons suivent FieldAbilities.
--}}
@php
    use App\Enums\FieldRequestStatus;
    use App\Enums\PaymentStatus;
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\FieldScreen;
    use App\Http\Controllers\Portail\Support\FileHistory;
    use App\Http\Controllers\Portail\Support\Figure;

    $status = $fieldRequest->status;
    $type = $fieldRequest->type;
    $isDraft = $status === FieldRequestStatus::Draft;
    $mission = $fieldRequest->escortMission;
    $notCancellable = in_array($status, [FieldRequestStatus::Submitted, FieldRequestStatus::Confirmed], true) && $fieldRequest->isPastDue();
@endphp
@extends('layouts.portail-app', ['active' => $menu, 'title' => $fieldRequest->reference])

@section('content')
    <x-portail.page-title :eyebrow="$type->label()" :title="$fieldRequest->reference" :text="FieldScreen::subject($fieldRequest)">
        <a href="{{ route('app.field.index', $type->segment()) }}" class="ep-go">{{ __('portail.field.actions.back') }}</a>
    </x-portail.page-title>
    <x-portail.other-organization :file="$fieldRequest" />

    <section class="ep-panel dc-next" id="paiement" aria-labelledby="suite">
        <div class="dc-next-text">
            <x-portail.status-badge :status="$status" />
            <h2 class="ep-h3" id="suite">{{ __('portail.field.next.'.$status->value) }}</h2>
            @if ($status === FieldRequestStatus::Rejected && filled($fieldRequest->rejection_reason))
                <p class="dc-reason">{{ __('portail.dashboard.reason', ['reason' => $fieldRequest->rejection_reason]) }}</p>
            @endif
            @if ($fieldRequest->amountDue() !== null && ! $isPaid)
                <p class="ep-txt">{{ __('portail.bsc.fees.due') }} <b>{{ $screen->fee($fieldRequest) }}</b></p>
                @if ($payment?->status === PaymentStatus::Failed)<p class="dc-refusal">{{ __('portail.bsc.payment.failed') }}</p>@endif
                @if ($payment?->status === PaymentStatus::Pending && ! $simulated)<p class="ep-sm">{{ __('portail.bsc.payment.pending') }}</p>@endif
            @endif
            @if ($missing)
                <p class="dc-blocked">{{ __('portail.field.missing') }} {{ implode(', ', $missing) }}.</p>
            @endif
            @foreach ($blockers as $text)<p class="dc-blocked">{{ $text }}</p>@endforeach
        </div>

        <div class="dc-actions">
            @if ($can['can_edit'])
                <x-portail.pill :variant="$can['can_submit'] ? 'line' : 'dark'" :href="route('app.field.edit', $fieldRequest)">{{ __('portail.field.actions.edit') }}</x-portail.pill>
            @endif
            @if ($can['can_submit'])
                <form method="post" action="{{ route('app.field.submit', $fieldRequest) }}" data-once>
                    @csrf
                    <x-portail.pill type="submit" icon="arrow">{{ __('portail.field.actions.submit') }}</x-portail.pill>
                </form>
            @endif
            @if ($can['can_pay'])
                <form method="post" action="{{ route('app.field.pay', $fieldRequest) }}" data-once>
                    @csrf
                    <input type="hidden" name="cle" value="{{ Str::uuid() }}" autocomplete="off">
                    <x-portail.pill type="submit" icon="arrow">{{ __('portail.field.actions.'.($payment?->status === PaymentStatus::Pending ? 'pay_again' : 'pay')) }}</x-portail.pill>
                </form>
            @endif
            @if (in_array($status, [FieldRequestStatus::Rejected, FieldRequestStatus::Cancelled], true))
                @can('draft', $fieldRequest->organization)
                    @if ($fieldRequest->organization->is(auth()->user()->currentOrganization()))<x-portail.pill variant="line" :href="route('app.field.index', $type->segment())" icon="plus">{{ __('portail.field.actions.new') }}</x-portail.pill>@endif
                @endcan
            @endif
        </div>

        @if ($simulated)
            <div class="dc-simulated">
                <p class="ep-label">{{ __('portail.bsc.payment.simulated') }}</p>
                <p class="ep-sm">{{ __('portail.bsc.payment.simulated_text') }}</p>
                @if (app()->isLocal())
                    <p class="ep-sm">{{ __('portail.bsc.payment.simulated_command') }}</p>
                    <code tabindex="0">php artisan portail:simulate-payment {{ $payment->uuid }}</code>
                @endif
            </div>
        @endif
    </section>

    <div class="dc-columns">
        <div class="dc-main dc-stack">
            <section class="ep-card" aria-labelledby="infos">
                <h2 class="ep-h3" id="infos">{{ __('portail.field.show.details') }}</h2>
                @include('portail.app.documents.bsc-details', ['details' => $screen->details($fieldRequest), 'todo' => $can['can_edit']])
                @foreach (array_filter([$fieldRequest->bscRequest ? ['app.bsc.show', $fieldRequest->bscRequest] : null, $fieldRequest->dutDocument ? ['app.dut.show', $fieldRequest->dutDocument] : null, $fieldRequest->convoy ? ['app.convoys.show', $fieldRequest->convoy] : null]) as [$route, $file])
                    @can('view', $file)<a href="{{ route($route, $file) }}" class="ep-go">{{ __('portail.actions.view') }} {{ $file->reference }}</a>@endcan
                @endforeach
            </section>

            @if ($mission)
                <section class="ep-card" aria-labelledby="mission">
                    <h2 class="ep-h3" id="mission">{{ __('portail.field.show.mission') }}</h2>
                    <dl class="dc-dl">
                        <dt>{{ __('portail.field.show.mission_status') }}</dt><dd><x-portail.status-badge :status="$mission->status" /></dd>
                        @if ($mission->departure_at)<dt>{{ __('portail.field.show.mission_departure') }}</dt><dd>{{ BscScreen::moment($mission->departure_at) }}</dd>@endif
                    </dl>
                </section>
            @endif

            @if ($fieldRequest->parkingStays->isNotEmpty())
                <section class="ep-card" aria-labelledby="sejours">
                    <h2 class="ep-h3" id="sejours">{{ __('portail.field.show.stays') }}</h2>
                    <x-portail.data-table min-width="520px" :caption="__('portail.field.show.stays')" :columns="[__('portail.field.show.plate'), __('portail.field.show.checked_in'), __('portail.field.show.checked_out')]">
                        @foreach ($fieldRequest->parkingStays as $stay)
                            <tr>
                                <td class="ref">{{ $stay->plate }}</td>
                                <td>{{ $stay->checked_in_at ? BscScreen::moment($stay->checked_in_at) : '—' }}</td>
                                <td>{{ $stay->checked_out_at ? BscScreen::moment($stay->checked_out_at) : __('portail.field.show.inside') }}</td>
                            </tr>
                        @endforeach
                    </x-portail.data-table>
                </section>
            @endif

            @if ($fieldRequest->warehouseLots->isNotEmpty())
                <section class="ep-card" aria-labelledby="lots">
                    <h2 class="ep-h3" id="lots">{{ __('portail.field.show.lots') }}</h2>
                    <x-portail.data-table min-width="520px" :caption="__('portail.field.show.lots')" :columns="[__('portail.field.show.lot'), __('portail.field.show.entered'), __('portail.field.show.released')]">
                        @foreach ($fieldRequest->warehouseLots as $lot)
                            <tr>
                                <td>{{ $lot->description ?: '—' }}@if ($lot->weight_t !== null) · {{ Figure::format($lot->weight_t) }}&nbsp;t @endif</td>
                                <td>{{ $lot->entered_at ? BscScreen::moment($lot->entered_at) : '—' }}</td>
                                <td>{{ $lot->released_at ? BscScreen::moment($lot->released_at) : __('portail.field.show.in_stock') }}</td>
                            </tr>
                        @endforeach
                    </x-portail.data-table>
                </section>
            @endif
        </div>

        <div class="dc-aside">
            <section class="ep-card" aria-labelledby="frais">
                <h2 class="ep-h4" id="frais">{{ __('portail.field.show.fees') }}</h2>
                <dl class="dc-dl">
                    <dt>{{ __('portail.field.show.amount') }}</dt><dd>{{ $screen->fee($fieldRequest) }}</dd>
                    @if ($payment)
                        <dt>{{ __('portail.bsc.payment.label') }}</dt><dd><x-portail.status-badge :status="$payment->status" /></dd>
                        @if ($payment->paid_at)<dt>{{ __('portail.bsc.payment.paid_at') }}</dt><dd>{{ BscScreen::moment($payment->paid_at) }}</dd>@endif
                    @endif
                </dl>
                @if ($receipt)
                    <a href="{{ $receipt }}" class="ep-go">{{ __('portail.field.actions.receipt') }} <x-portail.icon name="download" size="16" stroke="2" /></a>
                @elseif ($isPaid)
                    <p class="ep-sm">{{ __('portail.bsc.payment.receipt_pending') }}</p>
                @endif
            </section>

            <section class="ep-card" aria-labelledby="historique">
                <h2 class="ep-h4" id="historique">{{ __('portail.bsc.history.title') }}</h2>
                <ol class="dc-history">
                    @foreach (FileHistory::of($fieldRequest, __('portail.bsc.history.created')) as $event)
                        <li>
                            <b>{{ $event['label'] }}</b>
                            <span class="ep-xs">{{ $event['date'] }} · {{ $event['by'] }}</span>
                            @if (filled($event['comment']))<p class="ep-sm">{{ $event['comment'] }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </section>

            @if ($can['can_cancel'])
                {{-- Confirmation sans JavaScript. --}}
                <details class="dc-cancel">
                    <summary>{{ __('portail.field.actions.cancel') }}</summary>
                    <form method="post" action="{{ route('app.field.cancel', $fieldRequest) }}" data-once>
                        @csrf
                        <p class="ep-sm">{{ __('portail.field.confirm.'.($isDraft ? 'cancel_draft' : 'cancel_sent')) }}</p>
                        <x-portail.pill variant="line" type="submit" small>{{ __('portail.field.actions.confirm_cancel') }}</x-portail.pill>
                    </form>
                </details>
            @elseif ($notCancellable)
                <p class="ep-sm">{{ __('portail.field.not_cancellable') }}</p>
            @endif

            <div class="ep-dark">
                <h2 class="ep-num-label">{{ __('portail.nav.help') }}</h2>
                <p class="ep-sm">{{ __('portail.field.help_text') }}</p>
                <a href="{{ route('services.show', FieldScreen::SHEETS[$type->value]) }}" class="ep-go">{{ __('portail.field.sheet') }}</a>
                <a href="{{ route('help') }}" class="ep-go">{{ __('portail.help.contact') }}</a>
            </div>
        </div>
    </div>
@endsection
