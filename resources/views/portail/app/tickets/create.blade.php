{{--
    Nouveau ticket (sans source dans la maquette : mêmes éléments que les formulaires de dossier). Au nom de la structure
    active (CheckShownOrganization, ActiveOrganization::expect()) ; OpenTicket refait tous les contrôles.
--}}
@php
    use App\Http\Controllers\Portail\Support\TicketScreen;
@endphp
@extends('layouts.portail-app', ['active' => 'tickets', 'title' => __('portail.tickets.create.title')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.app.tickets')" :title="__('portail.tickets.create.title')" :text="__('portail.tickets.create.lead')">
        <a href="{{ route('app.tickets.index') }}" class="ep-go">{{ __('portail.tickets.create.back') }}</a>
    </x-portail.page-title>

    <div class="dc-columns">
        <section class="ep-card du-card dc-main" aria-labelledby="titre-ticket">
            <h2 class="sr-only" id="titre-ticket">{{ __('portail.tickets.create.title') }}</h2>
            <form method="post" action="{{ route('app.tickets.store') }}" enctype="multipart/form-data" class="dc-form" novalidate data-once x-data="portailFile({{ TicketScreen::attachmentBytes() }})">
                @csrf
                <x-portail.creation-fields />

                @if ($errors->any())
                    <p class="flash flash--error" role="alert">{{ __('portail.bsc.errors.summary') }}</p>
                @endif

                <p class="ep-sm">{{ __('portail.tickets.create.organization', ['organization' => $organization->legal_name]) }}</p>
                <div class="ep-form">
                    <x-portail.field name="service" type="select" :label="__('portail.tickets.create.service')" :options="$services" :value="$service" full />
                    <x-portail.field name="subject" :label="__('portail.tickets.create.subject')" required :maxlength="config('portail.tickets.subject_max')" full />
                    <x-portail.field name="body" type="textarea" :label="__('portail.tickets.create.body')" required rows="8" :maxlength="config('portail.tickets.body_max')" :help="__('portail.tickets.create.body_help', ['max' => \App\Http\Controllers\Portail\Support\Figure::format(config('portail.tickets.body_max'))])" full />
                    <div class="tk-full">
                        <x-portail.field name="attachment" type="file" :label="__('portail.tickets.create.attachment')" :help="__('portail.tickets.create.attachment_help', ['limit' => TicketScreen::attachmentLimit()])" accept=".pdf,.jpg,.jpeg,.png" @change="check($event)" />
                        <template x-if="tooLarge"><p class="ep-err" role="alert">{{ __('portail.tickets.errors.attachment_too_large', ['limit' => TicketScreen::attachmentLimit()]) }}</p></template>
                    </div>
                </div>
                <x-portail.pill type="submit" icon="arrow" class="tk-submit">{{ __('portail.tickets.create.submit') }}</x-portail.pill>
            </form>
        </section>

        <div class="dc-aside">@include('portail.app.tickets.aside')</div>
    </div>
@endsection
