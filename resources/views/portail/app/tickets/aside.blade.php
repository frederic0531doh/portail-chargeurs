{{-- Encadré des écrans d'assistance : délai de réponse (non fourni par l'OIC) et coordonnées (settings.contact, SiteComposer). --}}
<div class="ep-dark">
    <p class="ep-num-label">{{ __('portail.tickets.delay') }}</p>
    <p class="ep-sm" lang="fr">[à fournir]</p>
    <p class="ep-label tk-dark-label">{{ __('portail.tickets.other_contact') }}</p>
    <p class="ep-sm tk-contact"><x-portail.contact-link type="phone" :value="$contact['phone'] ?? null" /><br><x-portail.contact-link type="email" :value="$contact['email'] ?? null" /></p>
</div>
