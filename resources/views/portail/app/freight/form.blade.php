{{--
    Offre de fret complète (sans source dans la maquette : champs de l'encadré « Publier », plus description, clôture et
    budget). `offer` n'existe pas encore en base sur /espace/fret/offres/nouvelle. « Publier l'offre » enregistre puis
    publie (PublishFreightOffer refait le contrôle complet) ; sans ce droit, le brouillon attend le titulaire ou un
    gestionnaire.
--}}
@php
    $isNew = ! $offer->exists;
    $value = fn (string $field) => $values[$field] ?? null;
@endphp
@extends('layouts.portail-app', ['active' => 'fret', 'title' => $isNew ? __('portail.freight.form.create') : $offer->reference])

@section('content')
    <div class="fr">
        <x-portail.page-title :eyebrow="__('portail.app.freight')" :title="$isNew ? __('portail.freight.form.create') : __('portail.freight.form.edit', ['reference' => $offer->reference])" :text="__('portail.freight.form.text')">
            <a href="{{ $isNew ? route('app.freight.index') : route('app.freight.offers.show', $offer) }}" class="ep-go">{{ __('portail.freight.actions.back') }}</a>
        </x-portail.page-title>
        @unless ($isNew)<x-portail.other-organization :file="$offer" />@endunless

        @if (! $canPublish && $notice = app(\App\Http\Controllers\Portail\Support\FreightScreen::class)->publishNotice(auth()->user(), $isNew ? auth()->user()->currentOrganization() : $offer->organization))
            <p class="flash" role="status">{{ $notice }}</p>
        @endif

        <section class="ep-card du-card" aria-labelledby="titre-offre">
            <form method="post" action="{{ $isNew ? route('app.freight.offers.store') : route('app.freight.offers.update', $offer) }}" class="dc-form" novalidate data-once>
                @csrf
                @if ($isNew)
                    <x-portail.creation-fields />
                @else
                    @method('put')
                @endif

                @if ($errors->any())
                    <p class="flash flash--error" role="alert">{{ __('portail.bsc.errors.summary') }}</p>
                @endif

                <h2 class="ep-h3" id="titre-offre">{{ __('portail.freight.form.route') }}</h2>
                <div class="ep-form du-form">
                    <x-portail.field name="origin" :label="__('portail.freight.fields.origin')" :value="$value('origin')" :placeholder="__('portail.freight.publish.origin_placeholder')" maxlength="255" required />
                    <x-portail.field name="destination" :label="__('portail.freight.fields.destination')" :value="$value('destination')" :placeholder="__('portail.freight.publish.destination_placeholder')" maxlength="255" required />
                </div>

                <h2 class="ep-h3">{{ __('portail.freight.form.goods') }}</h2>
                <div class="ep-form du-form">
                    <x-portail.field name="goods_type" :label="__('portail.freight.fields.goods_type')" :value="$value('goods_type')" :placeholder="__('portail.freight.publish.goods_placeholder')" maxlength="100" required />
                    <x-portail.field name="weight_t" :label="__('portail.freight.fields.weight_t')" :value="$value('weight_t')" :help="__('portail.freight.help.weight')" inputmode="decimal" autocomplete="off" required />
                    <x-portail.field name="truck_type" type="select" :label="__('portail.freight.fields.truck_type')" :value="$value('truck_type')" :options="$truckTypes" required />
                    <x-portail.field name="goods_description" type="textarea" :label="__('portail.freight.fields.goods_description_optional')" :value="$value('goods_description')" maxlength="2000" full />
                </div>

                <h2 class="ep-h3">{{ __('portail.freight.form.schedule') }}</h2>
                <div class="ep-form du-form">
                    <x-portail.field name="pickup_date" type="date" :label="__('portail.freight.fields.pickup_date_long')" :value="$value('pickup_date')" required />
                    <x-portail.field name="closing_at" type="datetime-local" :label="__('portail.freight.fields.closing_at')" :value="$value('closing_at')" :help="__('portail.freight.help.closing')" />
                    <x-portail.field name="budget_xof" :label="__('portail.freight.fields.budget_xof')" :value="$value('budget_xof')" :help="__('portail.freight.help.budget')" inputmode="numeric" autocomplete="off" />
                </div>
                <p class="ep-xs">{{ __('portail.freight.form.required_note') }}</p>

                <div class="dc-nav">
                    <x-portail.pill variant="line" :href="$isNew ? route('app.freight.index') : route('app.freight.offers.show', $offer)">{{ __('portail.freight.actions.back') }}</x-portail.pill>
                    <span>
                        <x-portail.pill :variant="$canPublish ? 'line' : 'dark'" type="submit" name="suite" value="brouillon">{{ __('portail.freight.actions.save') }}</x-portail.pill>
                        @if ($canPublish)
                            <x-portail.pill type="submit" name="suite" value="publier" icon="arrow">{{ __('portail.freight.actions.publish') }}</x-portail.pill>
                        @endif
                    </span>
                </div>
            </form>
        </section>
    </div>
@endsection
