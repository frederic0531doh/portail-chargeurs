{{--
    Suivi d'un ticket invité par le lien signé reçu par e-mail (GuestTicketLink, route help.tickets.show). Page
    personnelle : en-têtes noindex et no-store, adresses signées avec la même échéance que le lien reçu. Fil des messages
    visibles seulement ; réponse (sans pièce jointe) et clôture selon TicketAbilities::for(null, …).
--}}
@php
    use App\Enums\TicketStatus;
    use App\Http\Controllers\Portail\Support\BscScreen;

    $status = $ticket->status;
@endphp
@extends('layouts.portail-public', ['active' => 'Aide', 'title' => __('portail.help.ticket.title', ['reference' => $ticket->reference])])

@push('styles')<meta name="robots" content="noindex, nofollow">@endpush

@section('content')
    <section class="ep-sec hp-ticket">
        <div class="ep-wrap tk-guest">
            <nav aria-label="{{ __('portail.service.breadcrumb') }}" class="sv-crumbs tk-crumbs">
                <a href="{{ route('help') }}">{{ __('portail.nav.help') }}</a>
                <span aria-current="page">{{ $ticket->reference }}</span>
            </nav>
            <div class="pagetitle">
                <div>
                    <span class="mx-eyebrow">{{ __('portail.help.eyebrow') }}</span>
                    <h1 class="ep-h2">{{ __('portail.help.ticket.title', ['reference' => $ticket->reference]) }}</h1>
                    <p class="ep-sm">{{ $ticket->subject }}</p>
                </div>
            </div>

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
                    @if ($can['can_reply'])<x-portail.pill href="#repondre" variant="line">{{ __('portail.tickets.show.reply') }}</x-portail.pill>@endif
                    @if ($status === TicketStatus::Closed)<x-portail.pill :href="route('help').'#ticket'" icon="plus">{{ __('portail.tickets.show.new_ticket') }}</x-portail.pill>@endif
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
                            <form method="post" action="{{ $replyUrl }}" class="dc-form" novalidate data-once>
                                @csrf
                                <x-portail.field name="body" type="textarea" :label="__('portail.tickets.show.reply_label')" required rows="6" :maxlength="config('portail.tickets.body_max')" :help="__('portail.help.form.no_attachment')" />
                                <x-portail.pill type="submit" icon="arrow" class="tk-submit">{{ __('portail.tickets.show.reply_submit') }}</x-portail.pill>
                            </form>
                        </section>
                    @endif

                    @if ($can['can_close'])
                        <details class="dc-cancel">
                            <summary>{{ __('portail.tickets.show.close') }}</summary>
                            <form method="post" action="{{ $closeUrl }}" data-once>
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
                            <dt>{{ __('portail.help.ticket.requester') }}</dt><dd>{{ $ticket->name }}</dd>
                            <dt>{{ __('portail.tickets.show.opened_at') }}</dt><dd>{{ BscScreen::moment($ticket->created_at) }}</dd>
                            @if ($ticket->closed_at)<dt>{{ __('portail.tickets.show.closed_at') }}</dt><dd>{{ BscScreen::moment($ticket->closed_at) }}</dd>@endif
                        </dl>
                        <p class="ep-xs">{{ __('portail.help.ticket.lead') }} {{ __('portail.help.ticket.link_valid', ['date' => \App\Support\DisplayDate::format($expires)]) }}</p>
                    </section>
                    @include('portail.app.tickets.aside')
                </div>
            </div>
        </div>
    </section>
@endsection
