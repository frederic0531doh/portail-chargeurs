{{-- Coordonnées d'une partie (FreightContacts::for) ; null : masquées tant que la structure active n'est pas vérifiée. --}}
@if ($contacts)
    <dl class="dc-dl">
        <dt>{{ __('portail.freight.contacts.name') }}</dt><dd>{{ $contacts['legal_name'] }}</dd>
        <dt>{{ __('portail.freight.contacts.phone') }}</dt>
        <dd>@if (filled($contacts['phone']))<a href="tel:{{ preg_replace('/[^+\d]/', '', $contacts['phone']) }}">{{ $contacts['phone'] }}</a>@else<span class="dc-none">{{ __('portail.freight.contacts.none') }}</span>@endif</dd>
        <dt>{{ __('portail.freight.contacts.email') }}</dt>
        <dd>@if (filled($contacts['email']))<a href="mailto:{{ $contacts['email'] }}">{{ $contacts['email'] }}</a>@else<span class="dc-none">{{ __('portail.freight.contacts.none') }}</span>@endif</dd>
        <dt>{{ __('portail.freight.contacts.city') }}</dt>
        <dd>@if (filled($contacts['city'])){{ $contacts['city'] }}@else<span class="dc-none">{{ __('portail.freight.contacts.none') }}</span>@endif</dd>
    </dl>
@else
    <p class="ep-xs">{{ __('portail.freight.contacts.hidden') }}</p>
@endif
