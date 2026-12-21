{{--
    « Une nouvelle offre de fret » (encadré sombre d'App-BourseFret.dc.html). Le titulaire ou un gestionnaire d'une
    structure vérifiée publie directement (`suite=publier`) ; les autres enregistrent un brouillon. La marchandise,
    exigée à la publication (FreightOfferFields::REQUIRED), est ajoutée aux champs de la maquette.
--}}
@php
    $organization = auth()->user()->currentOrganization();
    $canPublish = auth()->user()->can('submit', $organization);
@endphp
<span class="ep-num-label">{{ __('portail.freight.publish.eyebrow') }}</span>
<h2 class="ep-h3 fr-publish-title" id="publier-titre">{{ __('portail.freight.publish.title') }}</h2>
@can('draft', $organization)
    <form method="post" action="{{ route('app.freight.offers.store') }}" class="fr-publish" novalidate data-once>
        @csrf
        <x-portail.creation-fields />
        <input type="hidden" name="suite" value="{{ $canPublish ? 'publier' : 'brouillon' }}">
        @if ($errors->any())
            <p class="flash flash--error" role="alert">{{ __('portail.bsc.errors.summary') }}</p>
        @endif
        <x-portail.field name="origin" id="po" :label="__('portail.freight.fields.origin')" :placeholder="__('portail.freight.publish.origin_placeholder')" maxlength="255" :required="$canPublish" :mark="false" />
        <x-portail.field name="destination" id="pd" :label="__('portail.freight.fields.destination')" :placeholder="__('portail.freight.publish.destination_placeholder')" maxlength="255" :required="$canPublish" :mark="false" />
        <x-portail.field name="goods_type" id="pm" :label="__('portail.freight.fields.goods_type')" :placeholder="__('portail.freight.publish.goods_placeholder')" maxlength="100" :required="$canPublish" :mark="false" />
        <div class="fr-pair">
            <x-portail.field name="weight_t" id="pt" :label="__('portail.freight.fields.weight_t')" placeholder="t" inputmode="decimal" autocomplete="off" :required="$canPublish" :mark="false" />
            <x-portail.field name="pickup_date" id="pdt" type="date" :label="__('portail.freight.fields.pickup_date')" :required="$canPublish" :mark="false" />
        </div>
        <x-portail.field name="truck_type" id="pc" type="select" :label="__('portail.freight.fields.truck_type')" :options="['' => __('portail.freight.fields.choose'), ...\App\Enums\TruckType::options()]" :required="$canPublish" :mark="false" />
        <button type="submit" class="ep-pill ep-pill--dark fr-publish-btn">{{ __('portail.freight.actions.'.($canPublish ? 'publish' : 'save')) }}<span class="ep-dot"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></span></button>
        <a href="{{ route('app.freight.offers.create') }}" class="ep-go">{{ __('portail.freight.publish.more') }}</a>
        <p class="ep-xs">{{ __('portail.freight.contacts.notice') }}</p>
    </form>
@else
    <p class="ep-sm">{{ __('portail.freight.notices.suspended') }}</p>
@endcan
