{{--
    Aide (aucune maquette) : bandeau et cartes de la fiche service. Styles : pages/service.css, pages/aide.css et
    pages/assistance.css. Ticket sans compte (#ticket) : GuestTicketController, protégé par TicketSpamGuard (champ piège
    et jeton de formulaire). Un chargeur connecté est renvoyé vers son espace.
--}}
@extends('layouts.portail-public', ['active' => 'Aide', 'title' => __('portail.nav.help'), 'description' => __('portail.help.description')])

@php
    $address = array_filter([$contact['address'] ?? null, $contact['postal_box'] ?? null], \App\Http\Controllers\Portail\Support\Catalog::isProvided(...));
    $byCategory = $published->groupBy(fn ($service) => $service->category->value);
    $isShipper = (bool) auth()->user()?->isShipper();
    $services = ['' => __('portail.help.form.service_none'), ...$published->mapWithKeys(fn ($service) => [$service->slug => (string) $service->t('title')])->all()];
    $chosen = is_string(request()->query('service')) && isset($services[request()->query('service')]) ? request()->query('service') : '';
    $sent = session('ticket_sent');
    $refused = session('ticket_refused');
@endphp

@section('content')
    <section class="pagehead">
        <svg aria-hidden="true" viewBox="0 0 1440 460" preserveAspectRatio="none" class="sv-routes">
            <path class="mx-route" d="M-40 400 C 320 330, 560 440, 860 330 S 1260 180, 1500 220" fill="none" stroke="#F27E2F" stroke-width="2"></path>
            <path class="mx-route slow" d="M-40 440 C 420 400, 700 460, 1000 400 S 1320 330, 1500 360" fill="none" stroke="#BDC8DC" stroke-width="1.2"></path>
        </svg>
        <div class="ep-wrap sv-head">
            <div class="sv-intro">
                <nav aria-label="{{ __('portail.service.breadcrumb') }}" class="sv-crumbs">
                    <a href="{{ route('home') }}">{{ __('portail.nav.home') }}</a>
                    <span aria-current="page">{{ __('portail.nav.help') }}</span>
                </nav>
                <span class="mx-eyebrow">{{ __('portail.help.eyebrow') }}</span>
                <h1 class="sv-h1">{{ __('portail.help.title') }}</h1>
                <span aria-hidden="true" class="sv-rule"></span>
                <p class="sv-lead">{{ __('portail.help.lead') }}</p>
            </div>
            <div class="mx-glass hp-contact" id="contact">
                <h2 class="ep-h3">{{ __('portail.help.contact') }}</h2>
                <dl>
                    @foreach (['phone', 'email'] as $type)
                        <div><dt>{{ __('portail.help.'.$type) }}</dt><dd class="hp-strong"><x-portail.contact-link :type="$type" :value="$contact[$type] ?? null" /></dd></div>
                    @endforeach
                    <div><dt>{{ __('portail.help.address') }}</dt><dd lang="fr">@forelse ($address as $line){{ $line }}@unless ($loop->last)<br>@endunless @empty[à fournir]@endforelse</dd></div>
                    {{-- TODO portail-api : horaires d'ouverture, absents de settings.contact. --}}
                    <div><dt>{{ __('portail.help.hours') }}</dt><dd lang="fr">[à fournir]</dd></div>
                </dl>
            </div>
        </div>
    </section>

    <section class="ep-sec" id="questions">
        <div class="ep-wrap">
            <x-portail.section-head :eyebrow="__('portail.help.faq_eyebrow')" :title="__('portail.help.faq_title')" :accent="__('portail.help.faq_accent')" />
            <div class="ep-split sv-split">
                <div class="main hp-faqs">
                    @forelse ($groups as $group)
                        @php $service = $group['service']; @endphp
                        <div class="hp-group">
                            <div class="hp-group-head">
                                @if ($service)
                                    <x-portail.translated :model="$service" field="title" tag="h3" class="ep-h3" />
                                    <a href="{{ route('services.show', $service) }}" class="ep-go">{{ __('portail.actions.see_sheet') }}<span class="sr-only"> {{ $service->code }}</span> <x-portail.icon name="arrow" size="16" stroke="2" /></a>
                                @else
                                    <h3 class="ep-h3">{{ __('portail.help.faq_general') }}</h3>
                                @endif
                            </div>
                            <x-portail.accordion :items="$group['faqs']" :id="'faq-'.($service->slug ?? 'general')" :open="$loop->first ? 0 : -1" />
                        </div>
                    @empty
                        <div class="ep-card"><x-portail.empty-state icon="search" :title="__('portail.help.faq_empty')" :text="__('portail.help.faq_empty_text')" /></div>
                    @endforelse
                </div>

                <aside class="side">
                    <div class="ep-dark">
                        <h2 class="ep-h3">{{ __('portail.help.account') }}</h2>
                        @if ($spaceUrl)
                            <p class="ep-sm">{{ __('portail.help.account_member') }}</p>
                            <x-portail.pill :href="$spaceUrl" icon="arrow" class="sv-action">{{ __('portail.actions.my_space') }}</x-portail.pill>
                        @else
                            <p class="ep-sm">{{ $registrationOpen ? __('portail.auth.register_text') : __('domain.registration_closed') }}</p>
                            <x-portail.pill :href="route('login')" icon="login" class="sv-action">{{ __('portail.actions.login') }}</x-portail.pill>
                            @if ($registrationOpen)
                                <x-portail.pill :href="route('register')" variant="ghost" class="sv-action">{{ __('portail.actions.register_shipper') }}</x-portail.pill>
                            @endif
                            <a href="{{ route('password.request') }}" class="hp-forgot">{{ __('portail.auth.forgot') }}</a>
                        @endif
                    </div>
                </aside>
            </div>
        </div>
    </section>

    <section class="ep-sec hp-ticket" id="ticket" aria-labelledby="titre-ticket" tabindex="-1">
        <div class="ep-wrap">
            <x-portail.section-head id="titre-ticket" :eyebrow="__('portail.help.ticket_eyebrow')" :title="__('portail.help.ticket_title')" :accent="__('portail.help.ticket_accent')" />
            <div class="ep-split sv-split">
                <div class="main">
                    @if ($sent)
                        <div class="ep-card hp-sent" role="status">
                            <span class="pt-ic" aria-hidden="true"><x-portail.icon name="check" /></span>
                            <h3 class="ep-h3">{{ __('portail.help.form.sent_title') }}</h3>
                            <p class="ep-txt">{{ __('portail.help.form.sent', ['reference' => $sent['reference'], 'email' => $sent['email']]) }}</p>
                            <p class="ep-sm">{{ __('portail.help.form.sent_spam') }}</p>
                        </div>
                    @elseif ($isShipper)
                        <div class="ep-card hp-sent">
                            <p class="ep-txt">{{ __('portail.help.form.member') }}</p>
                            <x-portail.pill :href="route('app.tickets.create', array_filter(['service' => $chosen]))" icon="arrow">{{ __('portail.help.form.member_action') }}</x-portail.pill>
                        </div>
                    @else
                        <form method="post" action="{{ route('help.tickets.store') }}" class="ep-card dc-form hp-form" novalidate data-once>
                            @csrf
                            <input type="hidden" name="{{ \App\Support\Ticket\TicketSpamGuard::FORM_TOKEN }}" value="{{ \App\Support\Ticket\TicketSpamGuard::formToken() }}">
                            {{-- Champ piège : invisible et hors de l'ordre de tabulation, il doit rester vide. --}}
                            <div class="hp-trap" aria-hidden="true">
                                <label for="f-{{ \App\Support\Ticket\TicketSpamGuard::HONEYPOT }}">{{ __('portail.help.form.honeypot') }}</label>
                                <input type="text" id="f-{{ \App\Support\Ticket\TicketSpamGuard::HONEYPOT }}" name="{{ \App\Support\Ticket\TicketSpamGuard::HONEYPOT }}" value="" tabindex="-1" autocomplete="off">
                            </div>

                            @if ($refused)
                                <div class="flash flash--error hp-refused" role="alert">
                                    <p class="ep-h4">{{ __('portail.help.form.'.($refused['code'] === 'ticket.too_many' ? 'too_many_title' : 'rejected_title')) }}</p>
                                    <p>{{ $refused['message'] }}</p>
                                </div>
                            @elseif ($errors->any())
                                <p class="flash flash--error" role="alert">{{ __('portail.bsc.errors.summary') }}</p>
                            @endif

                            <p class="ep-sm">{{ __('portail.help.form.lead') }}</p>
                            <div class="ep-form">
                                <x-portail.field name="name" :label="__('portail.help.form.name')" required maxlength="255" autocomplete="name" />
                                <x-portail.field name="email" type="email" :label="__('portail.help.form.email')" required maxlength="255" autocomplete="email" :help="__('portail.help.form.email_help')" />
                                <x-portail.field name="phone" type="tel" :label="__('portail.help.form.phone')" maxlength="30" autocomplete="tel" />
                                <x-portail.field name="service" type="select" :label="__('portail.help.form.service')" :options="$services" :value="$chosen" />
                                <x-portail.field name="subject" :label="__('portail.help.form.subject')" required :maxlength="config('portail.tickets.subject_max')" full />
                                <x-portail.field name="body" type="textarea" :label="__('portail.help.form.body')" required rows="7" :maxlength="config('portail.tickets.body_max')" :help="__('portail.help.form.body_help', ['max' => \App\Http\Controllers\Portail\Support\Figure::format(config('portail.tickets.body_max'))])" full />
                            </div>
                            <p class="ep-xs">{{ __('portail.help.form.no_attachment') }}</p>
                            <x-portail.pill type="submit" icon="arrow" class="tk-submit">{{ __('portail.help.form.submit') }}</x-portail.pill>
                        </form>
                    @endif
                </div>

                <aside class="side">
                    <div class="ep-dark">
                        <h3 class="ep-h3">{{ __('portail.help.form.other') }}</h3>
                        <p class="ep-sm hm-contact"><x-portail.contact-link type="phone" :value="$contact['phone'] ?? null" /><br><x-portail.contact-link type="email" :value="$contact['email'] ?? null" /></p>
                        <p class="ep-num-label">{{ __('portail.help.form.delay') }}</p>
                        <p class="ep-sm" lang="fr">[à fournir]</p>
                    </div>
                </aside>
            </div>
        </div>
    </section>

    <section class="ep-wrap hp-services" id="fiches">
        <x-portail.section-head :eyebrow="__('portail.help.services_eyebrow')" :title="__('portail.help.services_title')" :accent="__('portail.help.services_accent')" />
        @if ($published->isEmpty())
            <div class="ep-card"><x-portail.empty-state icon="box" :title="__('portail.home.catalog_empty')" :text="__('portail.home.catalog_empty_text')" /></div>
        @else
            <div class="ep-grid ep-g3">
                @foreach (array_filter(['online', 'field', 'support'], $byCategory->has(...)) as $category)
                    <div class="hp-category">
                        <h3 class="mx-eyebrow">{{ __('portail.footer.'.$category) }}</h3>
                        <ul>
                            @foreach ($byCategory[$category] as $service)
                                <li><a href="{{ route('services.show', $service) }}" class="ep-row"><span class="pt-ic"><x-portail.icon :name="$service->icon ?? ''" /></span><x-portail.translated :model="$service" field="title" class="ep-label" /></a></li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
@endsection
