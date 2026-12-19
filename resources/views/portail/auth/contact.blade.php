{{-- Coordonnées de l'OIC (settings.contact). --}}
<div class="ep-panel ac-panel">
    <span class="ep-label">{{ $label }}</span>
    <p class="ep-sm"><x-portail.contact-link type="phone" :value="$contact['phone'] ?? null" /> · <x-portail.contact-link type="email" :value="$contact['email'] ?? null" /></p>
</div>
