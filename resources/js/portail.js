// Portail des Chargeurs (espace invité et espace chargeur) — sans Tailwind
// Les styles ont leur propre entrée Vite : resources/css/portail.css (chargée par les layouts).
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import focus from '@alpinejs/focus';
import intersect from '@alpinejs/intersect';

Alpine.plugin(collapse);
Alpine.plugin(focus);
Alpine.plugin(intersect);

// Onglets (<x-portail.tabs> + <x-portail.tab-panel>) : flèches, Origine et Fin au clavier.
Alpine.data('portailTabs', (initial) => ({
  tab: initial,
  move(event) {
    const tabs = [...event.currentTarget.querySelectorAll('[role="tab"]')];
    const index = tabs.indexOf(document.activeElement);
    const next = {
      ArrowRight: (index + 1) % tabs.length,
      ArrowLeft: (index - 1 + tabs.length) % tabs.length,
      Home: 0,
      End: tabs.length - 1,
    }[event.key];
    if (index < 0 || next === undefined) return;
    event.preventDefault();
    tabs[next].focus();
    this.tab = tabs[next].dataset.tab;
  },
}));

// Pièce jointe : un fichier trop lourd est refusé avant l'envoi. `max` en octets.
Alpine.data('portailFile', (max) => ({
  tooLarge: false,
  check(event) {
    this.tooLarge = (event.target.files[0]?.size ?? 0) > max;
    if (this.tooLarge) event.target.value = '';
  },
}));

// Formulaire [data-once] : un double clic n'envoie qu'une fois. Réarmé au retour sur la page.
document.addEventListener('submit', (event) => {
  const form = event.target;
  if (event.defaultPrevented || !form.matches('[data-once]')) return;
  if (form.dataset.sent) event.preventDefault();
  form.dataset.sent = '1';
});
window.addEventListener('pageshow', () => {
  document.querySelectorAll('[data-sent]').forEach((form) => delete form.dataset.sent);
});

window.Alpine = Alpine;
Alpine.start();
