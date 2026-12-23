{{--
    Fiche d'un ticket (adresse des e-mails : /espace/assistance/{uuid}). Sans source dans la maquette : mêmes éléments
    que les fiches de dossier (statut et suite, échanges, informations). Boutons selon TicketAbilities ; un ticket
    clôturé est en lecture seule. Le fil ne montre jamais une note interne (TicketScreen::thread()).
--}}
@php
    use App\Enums\TicketStatus;
    use App\Http\Controllers\Portail\Support\BscScreen;

    $status = $ticket->status;
    $user = auth()->user();
    $isMember = $ticket->organization && $user->organizations->contains('id', $ticket->organization_id);
@endphp
@extends('layouts.portail-app', ['active' => 'tickets', 'title' => $ticket->reference])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.app.tickets')" :title="$ticket->reference" :text="$ticket->subject">
        <a href="{{ route('app.tickets.index') }}" class="ep-go">{{ __('portail.tickets.create.back') }}</a>
    </x-portail.page-title>
    @if ($isMember)<x-portail.other-organization :file="$ticket" type="ticket" />@endif

    <section class="ep-panel dc-next" aria-labelledby="suite">
        <div class="dc-next-text">
            <x-portail.status-badge :status="$status" />
            <h2 class="ep-h3" id="suite">{{ __('portail.tickets.next.'.$status->value) }}</h2>
            @if ($status === TicketStatus::Closed)
                <p class="ep-sm">{{ __('portail.tickets.show.read_only') }}</p>
            @elseif ($status === TicketStatus::Resolved && $can['can_reply'])
                <p class="ep-sm">{{ __('portail.tickets.show.reopen') }}</p>
            @endif
        </div>
        <div class="dc-actions">
            @if ($can['can_reply'])
                <x-portail.pill href="#repondre" variant="line">{{ __('portail.tickets.show.reply') }}</x-portail.pill>
            @endif
            @if ($status === TicketStatus::Closed)
                @can('create', [\App\Models\Ticket::class, $user->currentOrganization()])
                    <x-portail.pill :href="route('app.tickets.create', array_filter(['service' => $ticket->service?->slug]))" icon="plus">{{ __('portail.tickets.show.new_ticket') }}</x-portail.pill>
                @endcan
            @endif
        </div>
    </section>

    <div class="dc-columns">
        <div class="dc-main dc-stack">
            <section class="ep-card" aria-labelledby="echanges">
                <h2 class="ep-h3" id="echanges">{{ __('portail.tickets.show.thread') }}</h2>
                @include('portail.tickets.thread')
            </section>

            @if ($can['can_reply'])
                <section class="ep-card" id="repondre" aria-labelledby="titre-reponse" tabindex="-1">
                    <h2 class="ep-h3" id="titre-reponse">{{ __('portail.tickets.show.reply') }}</h2>
                    @if ($status === TicketStatus::Resolved)<p class="ep-sm tk-reopen">{{ __('portail.tickets.show.reopen') }}</p>@endif
                    <form method="post" action="{{ route('app.tickets.reply', $ticket) }}" enctype="multipart/form-data" class="dc-form" novalidate data-once x-data="portailFile({{ $attachmentBytes }})">
                        @csrf
                        <div class="ep-form">
                            <x-portail.field name="body" type="textarea" :label="__('portail.tickets.show.reply_label')" required rows="6" :maxlength="config('portail.tickets.body_max')" full />
                            <div class="tk-full">
                                <x-portail.field name="attachment" type="file" :label="__('portail.tickets.create.attachment')" :help="__('portail.tickets.create.attachment_help', ['limit' => $attachmentLimit])" accept=".pdf,.jpg,.jpeg,.png" @change="check($event)" />
                                <template x-if="tooLarge"><p class="ep-err" role="alert">{{ __('portail.tickets.errors.attachment_too_large', ['limit' => $attachmentLimit]) }}</p></template>
                            </div>
                        </div>
                        <x-portail.pill type="submit" icon="arrow" class="tk-submit">{{ __('portail.tickets.show.reply_submit') }}</x-portail.pill>
                    </form>
                </section>
            @endif

            @if ($can['can_close'])
                {{-- Confirmation sans JavaScript. --}}
                <details class="dc-cancel">
                    <summary>{{ __('portail.tickets.show.close') }}</summary>
                    <form method="post" action="{{ route('app.tickets.close', $ticket) }}" data-once>
                        @csrf
                        <p class="ep-sm">{{ __('portail.tickets.show.close_text') }}</p>
                        <x-portail.pill variant="line" type="submit" small>{{ __('portail.tickets.show.close_confirm') }}</x-portail.pill>
                    </form>
                </details>
            @endif
        </div>

        <div class="dc-aside">
            <section class="ep-card" aria-labelledby="infos">
                <h2 class="ep-h4" id="infos">{{ __('portail.tickets.show.details') }}</h2>
                <dl class="dc-dl">
                    <dt>{{ __('portail.table.status') }}</dt><dd><x-portail.status-badge :status="$status" /></dd>
                    <dt>{{ __('portail.tickets.columns.service') }}</dt><dd>@if ($ticket->service)<x-portail.translated :model="$ticket->service" field="title" />@else{{ __('portail.tickets.no_service') }}@endif</dd>
                    @if ($ticket->organization)<dt>{{ __('portail.tickets.show.organization') }}</dt><dd>{{ $ticket->organization->legal_name }}</dd>@endif
                    <dt>{{ __('portail.tickets.show.opened_by') }}</dt><dd>{{ $ticket->name }}</dd>
                    <dt>{{ __('portail.tickets.show.opened_at') }}</dt><dd>{{ BscScreen::moment($ticket->created_at) }}</dd>
                    @if ($ticket->resolved_at && $status === TicketStatus::Resolved)<dt>{{ __('portail.tickets.show.resolved_at') }}</dt><dd>{{ BscScreen::moment($ticket->resolved_at) }}</dd>@endif
                    @if ($ticket->closed_at)<dt>{{ __('portail.tickets.show.closed_at') }}</dt><dd>{{ BscScreen::moment($ticket->closed_at) }}</dd>@endif
                </dl>
            </section>
            @include('portail.app.tickets.aside')
        </div>
    </div>
@endsection
