{{-- Camions disponibles d'un transporteur (OrganizationPolicy::offerTransport), dans l'encadré sombre de la maquette. --}}
<span class="ep-num-label">{{ __('portail.freight.publish.eyebrow') }}</span>
<h2 class="ep-h3 fr-publish-title" id="publier-titre">{{ __('portail.freight.publish.capacity_title') }}</h2>
<form method="post" action="{{ route('app.freight.capacities.store') }}" class="fr-publish" novalidate data-once>
    @csrf
    <x-portail.creation-fields />
    @if ($errors->any())
        <p class="flash flash--error" role="alert">{{ __('portail.bsc.errors.summary') }}</p>
    @endif
    <x-portail.field name="origin" id="co" :label="__('portail.freight.fields.origin')" :placeholder="__('portail.freight.publish.capacity_origin_placeholder')" maxlength="255" required :mark="false" />
    <x-portail.field name="destination" id="cd" :label="__('portail.freight.fields.destination_optional')" :placeholder="__('portail.freight.any_destination')" maxlength="255" />
    <div class="fr-pair">
        <x-portail.field name="capacity_t" id="ct" :label="__('portail.freight.fields.capacity_t')" placeholder="t" inputmode="decimal" autocomplete="off" required :mark="false" />
        <x-portail.field name="trucks_count" id="cn" type="number" :label="__('portail.freight.fields.trucks_count')" value="1" min="1" max="999" inputmode="numeric" />
    </div>
    <div class="fr-pair">
        <x-portail.field name="available_from" id="cf" type="date" :label="__('portail.freight.fields.available_from')" :min="\App\Models\FreightCapacity::today()" required :mark="false" />
        <x-portail.field name="available_to" id="cu" type="date" :label="__('portail.freight.fields.available_to')" :min="\App\Models\FreightCapacity::today()" />
    </div>
    <x-portail.field name="truck_type" id="cc" type="select" :label="__('portail.freight.fields.truck_type')" :options="['' => __('portail.freight.fields.choose'), ...\App\Enums\TruckType::options()]" required :mark="false" />
    <button type="submit" class="ep-pill ep-pill--dark fr-publish-btn">{{ __('portail.freight.actions.publish_capacity') }}<span class="ep-dot"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></span></button>
    <p class="ep-xs">{{ __('portail.freight.contacts.notice') }}</p>
</form>
