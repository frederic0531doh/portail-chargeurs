{{--
    Dossier (BSC, DUT, ticket…) d'une autre structure de la personne (lien d'un e-mail) : consultable, mais le reste de l'espace
    montre la structure active. Le bouton change de structure et garde la personne sur ce dossier.
    `type` : nom du champ envoyé, pour un dossier que Files::type() ne connaît pas (ticket).
--}}
@props(['file', 'type' => null])
@php
    $organization = $file->organization;
    $active = auth()->user()->currentOrganization();
@endphp
@unless ($organization->is($active))
    <div class="db-notice os-other" role="status">
        <p class="ep-h4 og-break">{{ __('portail.organization.elsewhere.title', ['organization' => $organization->legal_name]) }}</p>
        <p class="og-break">{{ __('portail.organization.elsewhere.text', ['current' => $active->legal_name]) }}</p>
        <form method="post" action="{{ route('app.organization.activate', $organization) }}" data-once>
            @csrf
            <input type="hidden" name="{{ $type ?? \App\Support\Shipper\Files::type($file) }}" value="{{ $file->uuid }}">
            <x-portail.pill type="submit" variant="line" small>{{ __('portail.organization.elsewhere.open') }}</x-portail.pill>
        </form>
    </div>
@endunless
