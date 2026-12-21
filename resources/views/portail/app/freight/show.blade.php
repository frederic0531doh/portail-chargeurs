{{--
    Fiche d'une offre de fret (sans source dans la maquette : style de la Bourse de Fret et des fiches BSC/DUT). Lue par
    la structure de l'offre (propositions reçues, décisions), par tout chargeur tant qu'elle est sur la place de marché
    (proposer un camion) et par les structures qui y ont proposé. Boutons selon FreightAbilities ; coordonnées selon
    FreightContacts.
--}}
@php
    use App\Enums\FreightOfferStatus;
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\FreightScreen;
    use App\Support\Freight\FreightAbilities;
    use App\Support\Freight\FreightContacts;
    use App\Support\Money;

    $user = auth()->user();
    $status = $offer->status;
    $isMember = $can['can_view_proposals'];
    $pending = $proposals->where('status', \App\Enums\FreightProposalStatus::Pending)->count();
    $details = array_filter([
        'goods_type' => $offer->goods_type,
        'goods_description' => $offer->goods_description,
        'weight_t' => FreightScreen::tonnes($offer->weight_t),
        'truck_type' => $offer->truck_type?->label(),
        'pickup_date_long' => $offer->pickup_date ? \App\Support\DisplayDate::format($offer->pickup_date, 'LL') : null,
        'closing_at' => $offer->closing_at ? BscScreen::moment($offer->closing_at) : null,
        'budget_xof' => $offer->budget_xof ? Money::xof($offer->budget_xof) : null,
        'published_at' => $offer->published_at ? BscScreen::moment($offer->published_at) : null,
    ], fn ($value) => $value !== null);
@endphp
@extends('layouts.portail-app', ['active' => 'fret', 'title' => $offer->reference])

@section('content')
    <div class="fr">
        <x-portail.page-title :eyebrow="__('portail.app.freight')" :title="$offer->reference" :text="FreightScreen::route($offer)">
            <a href="{{ route('app.freight.index', $isMember ? ['onglet' => 'publications'] : []) }}" class="ep-go">{{ __('portail.freight.actions.back') }}</a>
        </x-portail.page-title>
        @if ($isMember)<x-portail.other-organization :file="$offer" />@endif

        <section class="ep-panel dc-next" aria-labelledby="suite">
            <div class="dc-next-text">
                <x-portail.status-badge :status="$status" />
                <h2 class="ep-h3" id="suite">{{ $isMember ? __('portail.freight.next.'.$status->value) : __('portail.freight.next_public.'.($offer->isReceivingProposals() ? 'open' : 'closed')) }}</h2>
                @if ($offer->isReceivingProposals())
                    <p class="ep-txt">{{ __('portail.freight.show.receiving', ['date' => BscScreen::moment($offer->closing_at)]) }}</p>
                @endif
                @if ($isMember && filled($offer->cancellation_reason))
                    <p class="dc-reason">{{ __('portail.dashboard.reason', ['reason' => $offer->cancellation_reason]) }}</p>
                @endif
                @if ($missing)
                    <p class="dc-blocked">{{ __('portail.freight.show.missing') }} {{ collect($missing)->map(fn ($field) => __('portail.freight.fields.'.($field === 'pickup_date' ? 'pickup_date_long' : $field)))->implode(', ') }}.</p>
                @endif
                @if ($isMember && $status === FreightOfferStatus::Draft && ! $can['can_publish'] && $notice = $screen->publishNotice($user, $offer->organization))
                    <p class="dc-blocked">{{ $notice }}</p>
                @endif
            </div>
            <div class="dc-actions">
                @if ($can['can_edit'])
                    <x-portail.pill :variant="$can['can_publish'] ? 'line' : 'dark'" :href="route('app.freight.offers.edit', $offer)">{{ __('portail.freight.actions.edit') }}</x-portail.pill>
                @endif
                @if ($can['can_publish'])
                    <form method="post" action="{{ route('app.freight.offers.publish', $offer) }}" data-once>
                        @csrf
                        <x-portail.pill type="submit" icon="arrow">{{ __('portail.freight.actions.publish') }}</x-portail.pill>
                    </form>
                @endif
                @if ($can['can_close'])
                    {{-- Confirmation sans JavaScript. --}}
                    <details class="du-confirm">
                        <summary class="ep-pill ep-pill--blue">{{ __('portail.freight.actions.close') }}</summary>
                        <form method="post" action="{{ route('app.freight.offers.close', $offer) }}" data-once>
                            @csrf
                            <p class="ep-sm">{{ __('portail.freight.confirm.close') }}</p>
                            <x-portail.pill type="submit" icon="arrow">{{ __('portail.freight.actions.confirm_close') }}</x-portail.pill>
                        </form>
                    </details>
                @endif
                @if ($can['can_propose'])
                    <x-portail.pill href="#proposer" icon="arrow">{{ __('portail.freight.cta.propose') }}</x-portail.pill>
                @endif
            </div>
        </section>

        <div class="dc-columns">
            <div class="dc-main dc-stack">
                <section class="ep-card" aria-labelledby="offre">
                    <h2 class="ep-h3" id="offre">{{ __('portail.freight.show.offer') }}</h2>
                    <div class="ep-chips">
                        @foreach ($screen->offerChips($offer) as $chip)<span class="ep-chip ep-chip--tint">{{ $chip }}</span>@endforeach
                    </div>
                    <dl class="dc-dl">
                        <dt>{{ __('portail.freight.fields.origin') }}</dt><dd>{{ $offer->origin ?? __('portail.freight.to_define') }}</dd>
                        <dt>{{ __('portail.freight.fields.destination') }}</dt><dd>{{ $offer->destination ?? __('portail.freight.to_define') }}</dd>
                        @foreach ($details as $field => $value)
                            <dt>{{ __('portail.freight.fields.'.$field) }}</dt><dd>{{ $value }}</dd>
                        @endforeach
                        @unless (isset($details['budget_xof']))
                            <dt>{{ __('portail.freight.fields.budget_xof') }}</dt><dd><span class="dc-none">{{ __('portail.freight.show.not_set') }}</span></dd>
                        @endunless
                    </dl>
                </section>

                <section class="ep-card" id="propositions" aria-labelledby="propositions-titre">
                    <h2 class="ep-h3" id="propositions-titre">{{ $isMember ? __('portail.freight.show.proposals', ['count' => $proposals->where('status', '!=', \App\Enums\FreightProposalStatus::Withdrawn)->count()]) : __('portail.freight.show.my_proposals') }}</h2>
                    @if ($isMember && $pending > 0 && $offer->isReceivingProposals())
                        <p class="ep-sm">{{ __('portail.freight.show.compare') }}</p>
                    @endif
                    @if ($proposals->isEmpty())
                        <p class="ep-sm">{{ $isMember ? __('portail.freight.show.no_proposal') : __('portail.freight.show.no_proposal_mine') }}</p>
                    @else
                        <ul class="fr-proposals">
                            @foreach ($proposals as $proposal)
                                @php
                                    $abilities = $proposalAbilities[$proposal->uuid];
                                    $party = $isMember ? FreightContacts::for($user, $proposal->organization) : null;
                                    $context = $party['legal_name'] ?? Money::xof($proposal->price_xof);
                                @endphp
                                <li @class(['fr-proposal', 'on' => $offer->awarded_proposal_id === $proposal->id])>
                                    <div class="fr-proposal-head">
                                        <span class="fr-proposal-price">{{ Money::xof($proposal->price_xof) }}</span>
                                        <x-portail.status-badge :status="$proposal->status" />
                                    </div>
                                    <p class="ep-xs">
                                        {{ $isMember ? ($party['legal_name'] ?? __('portail.freight.who.carrier')) : __('portail.freight.who.your_proposal') }}
                                        · {{ trans_choice('portail.freight.who.trucks', $proposal->trucks_count) }}
                                        · {{ __('portail.freight.show.sent', ['date' => BscScreen::moment($proposal->created_at)]) }}
                                    </p>
                                    @if (filled($proposal->message))<p class="ep-sm fr-message">{{ $proposal->message }}</p>@endif
                                    @if ($isMember)
                                        <details class="fr-more">
                                            <summary>{{ __('portail.freight.contacts.title') }}<span class="sr-only"> · {{ $context }}</span></summary>
                                            @include('portail.app.freight.contacts', ['contacts' => $party])
                                        </details>
                                    @endif
                                    @if ($abilities['can_accept'] || $abilities['can_reject'] || $abilities['can_withdraw'])
                                        <div class="dc-actions">
                                            @foreach (['accept' => 'blue', 'reject' => 'line', 'withdraw' => 'line'] as $action => $variant)
                                                @if ($abilities['can_'.$action])
                                                    {{-- Confirmation sans JavaScript. --}}
                                                    <details class="du-confirm">
                                                        <summary class="ep-pill ep-pill--{{ $variant }} ep-pill--sm">{{ __('portail.freight.actions.'.$action) }}<span class="sr-only"> · {{ $context }}</span></summary>
                                                        <form method="post" action="{{ route('app.freight.offers.proposals.'.$action, [$offer, $proposal]) }}" data-once>
                                                            @csrf
                                                            <p class="ep-sm">{{ __('portail.freight.confirm.'.$action) }}</p>
                                                            <x-portail.pill type="submit" small>{{ __('portail.freight.actions.confirm_'.$action) }}</x-portail.pill>
                                                        </form>
                                                    </details>
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                @unless ($isMember)
                    <section class="ep-card" id="proposer" aria-labelledby="proposer-titre">
                        <h2 class="ep-h3" id="proposer-titre">{{ __('portail.freight.show.propose') }}</h2>
                        @if ($can['can_propose'])
                            <form method="post" action="{{ route('app.freight.offers.proposals.store', $offer) }}" class="dc-form" novalidate data-once>
                                @csrf
                                <x-portail.creation-fields />
                                @if ($errors->any())
                                    <p class="flash flash--error" role="alert">{{ __('portail.bsc.errors.summary') }}</p>
                                @endif
                                <div class="ep-form">
                                    <x-portail.field name="price_xof" :label="__('portail.freight.fields.price_xof')" :help="__('portail.freight.help.price')" inputmode="numeric" autocomplete="off" required />
                                    <x-portail.field name="trucks_count" type="number" :label="__('portail.freight.fields.trucks_count')" value="1" min="1" max="999" inputmode="numeric" />
                                    <x-portail.field name="message" type="textarea" :label="__('portail.freight.fields.message_optional')" maxlength="2000" full />
                                </div>
                                <div class="dc-nav">
                                    <span></span>
                                    <x-portail.pill type="submit" icon="arrow">{{ __('portail.freight.actions.propose') }}</x-portail.pill>
                                </div>
                            </form>
                        @else
                            <p class="ep-sm">{{ $proposeBlocker }}</p>
                        @endif
                    </section>
                @endunless
            </div>

            <div class="dc-aside">
                <section class="ep-card" aria-labelledby="chargeur">
                    <h2 class="ep-h4" id="chargeur">{{ __('portail.freight.show.shipper') }}</h2>
                    @if ($isMember)
                        <p class="ep-sm">{{ $offer->organization->legal_name }}</p>
                        <p class="ep-xs">{{ __('portail.freight.contacts.notice') }}</p>
                    @else
                        <p class="ep-xs">{{ __('portail.freight.who.shipper') }}</p>
                        @include('portail.app.freight.contacts', ['contacts' => $shipperContacts])
                    @endif
                </section>

                @if ($can['can_cancel'])
                    {{-- Confirmation sans JavaScript. --}}
                    <details class="dc-cancel">
                        <summary>{{ __('portail.freight.actions.cancel') }}</summary>
                        <form method="post" action="{{ route('app.freight.offers.cancel', $offer) }}" data-once>
                            @csrf
                            <p class="ep-sm">{{ __('portail.freight.confirm.'.($status === FreightOfferStatus::Draft ? 'cancel_draft' : 'cancel_open')) }}</p>
                            <x-portail.pill variant="line" type="submit" small>{{ __('portail.freight.actions.confirm_cancel') }}</x-portail.pill>
                        </form>
                    </details>
                @endif

                <div class="ep-dark">
                    <h2 class="ep-num-label">{{ __('portail.nav.help') }}</h2>
                    <p class="ep-sm">{{ __('portail.freight.help_text') }}</p>
                    <a href="{{ route('services.show', 'fret') }}" class="ep-go">{{ __('portail.freight.sheet') }}</a>
                    <a href="{{ route('help') }}" class="ep-go">{{ __('portail.help.contact') }}</a>
                </div>
            </div>
        </div>
    </div>
@endsection
