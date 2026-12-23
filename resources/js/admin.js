// Espace d'administration du portail. Les styles ont leur propre entrée Vite : resources/css/admin.css.
import Alpine from 'alpinejs';

// Thème clair ou sombre. Le choix enregistré est appliqué dans resources/views/admin/partials/head.blade.php.
const toggleTheme = () => {
  const theme = document.documentElement.dataset.theme === 'oic-dark' ? 'oic' : 'oic-dark';
  document.documentElement.dataset.theme = theme;
  try { localStorage.setItem('portail-admin-theme', theme); } catch {}
};

// Menu latéral sur tablette et téléphone : boutons utilisables au clavier, focus rendu à la fermeture.
const setDrawer = (open) => {
  const toggle = document.getElementById('admin-drawer');
  if (!toggle || toggle.checked === open) return;
  toggle.checked = open;
  // Le panneau devient visible après sa transition : le focus attend ce moment.
  setTimeout(() => document.querySelector(`[data-drawer="${open ? 'close' : 'open'}"]`)?.focus(), open ? 350 : 0);
};

document.addEventListener('click', (event) => {
  document.querySelectorAll('details[data-dropdown][open]').forEach((menu) => {
    if (!menu.contains(event.target)) menu.open = false;
  });

  const target = event.target.closest('[data-dialog-open], [data-dialog-close], [data-drawer], [data-theme-toggle]');
  if (!target) return;
  if (target.dataset.dialogOpen) document.getElementById(target.dataset.dialogOpen)?.showModal();
  else if ('dialogClose' in target.dataset) target.closest('dialog')?.close();
  else if (target.dataset.drawer) setDrawer(target.dataset.drawer === 'open');
  else toggleTheme();
});

document.addEventListener('keydown', (event) => {
  if (event.key !== 'Escape' || document.querySelector('dialog[open]')) return;
  const menu = document.querySelector('details[data-dropdown][open]');
  if (menu) {
    menu.open = false;
    menu.querySelector('summary').focus();
  } else {
    setDrawer(false);
  }
});

// Un formulaire marqué data-once ne part qu'une fois, même après un double clic.
document.addEventListener('submit', (event) => {
  const form = event.target.closest('form[data-once]');
  if (!form) return;
  if (form.dataset.sent) {
    event.preventDefault();
    return;
  }
  form.dataset.sent = '1';
  form.querySelector('button:not([type="button"])')?.setAttribute('aria-busy', 'true');
});

// Retour arrière du navigateur : la page gardée en mémoire redevient utilisable.
window.addEventListener('pageshow', () => document.querySelectorAll('form[data-sent]').forEach((form) => {
  delete form.dataset.sent;
  form.querySelector('[aria-busy]')?.removeAttribute('aria-busy');
}));

// Fichier plus gros que la taille acceptée (data-max-bytes) : refusé avant l'envoi, que le serveur viderait sans
// explication. Le formulaire ne part pas tant que le fichier n'est pas remplacé ; le serveur refait le contrôle.
document.addEventListener('change', (event) => {
  const input = event.target;
  if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.dataset.maxBytes) return;
  const tooLarge = [...(input.files ?? [])].some((file) => file.size > Number(input.dataset.maxBytes));
  input.setCustomValidity(tooLarge ? input.dataset.tooLarge : '');
  input.setAttribute('aria-invalid', tooLarge ? 'true' : 'false');
  if (tooLarge) input.reportValidity();
});

// Modale dont le motif a été refusé par le serveur : elle se rouvre avec son message.
document.querySelector('dialog[data-dialog-auto]')?.showModal();

// Sélection multiple de <x-admin.data-table>.
Alpine.data('adminTable', () => ({
  selected: 0,
  rows() { return [...this.$root.querySelectorAll('[data-select-row]')]; },
  toggleAll(checked) {
    this.rows().forEach((box) => { box.checked = checked; });
    this.refresh();
  },
  refresh() {
    const rows = this.rows();
    this.selected = rows.filter((box) => box.checked).length;
    const all = this.$root.querySelector('[data-select-all]');
    if (!all) return;
    all.checked = rows.length > 0 && this.selected === rows.length;
    all.indeterminate = this.selected > 0 && this.selected < rows.length;
  },
}));

// Frais d'un BSC : rappelle la décision avant l'envoi. Aucun choix ni montant n'est proposé ; le serveur refait le contrôle.
Alpine.data('feeDecision', (decision, amount) => ({
  decision,
  amount,
  get formatted() {
    const digits = this.amount.replace(/\s+/g, '');
    return /^[1-9]\d{0,11}$/.test(digits) ? `${Number(digits).toLocaleString('fr-FR')} FCFA` : null;
  },
}));

// Liste envoyée complète, dans l'ordre affiché : lignes d'une fiche service (étapes, pièces) ou éléments à réordonner
// (fiches, questions). `blank` : nouvelle ligne. Le serveur refait tous les contrôles.
Alpine.data('rowList', (rows = [], blank = {}) => ({
  rows: rows.map((row, index) => ({ errors: {}, ...row, key: index })),
  counter: rows.length,
  announcement: '',
  label(row, index) {
    return row.label || row.title_fr || row.label_fr || `Ligne ${index + 1}`;
  },
  focusRow(key, selector) {
    this.$nextTick(() => {
      const row = this.$root.querySelector(`[data-row-key="${key}"]`);
      (row?.querySelector(selector) ?? row?.querySelector('input:not([type="hidden"]), textarea, button:not(:disabled)'))?.focus();
    });
  },
  add() {
    const row = { errors: {}, ...structuredClone(blank), key: this.counter++ };
    this.rows.push(row);
    this.announcement = `Ligne ${this.rows.length} ajoutée.`;
    this.focusRow(row.key, 'input:not([type="hidden"]), textarea');
  },
  remove(index) {
    const [row] = this.rows.splice(index, 1);
    this.announcement = `« ${this.label(row, index)} » retirée de la liste. Enregistrez pour confirmer.`;
    const next = this.rows[Math.min(index, this.rows.length - 1)];
    if (next) this.focusRow(next.key, '[data-remove]');
    else this.$nextTick(() => this.$root.querySelector('[data-add]')?.focus());
  },
  move(index, offset) {
    const target = index + offset;
    if (target < 0 || target >= this.rows.length) return;
    const [row] = this.rows.splice(index, 1);
    this.rows.splice(target, 0, row);
    this.announcement = `« ${this.label(row, target)} » en position ${target + 1} sur ${this.rows.length}.`;
    const edge = (offset < 0 && target === 0) || (offset > 0 && target === this.rows.length - 1);
    this.focusRow(row.key, `[data-move="${(offset < 0) !== edge ? 'up' : 'down'}"]`);
  },
}));

window.Alpine = Alpine;
Alpine.start();
