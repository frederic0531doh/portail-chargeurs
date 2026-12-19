// Espace d'administration du portail — entrée Vite séparée (Tailwind + DaisyUI via admin.css)
import '../css/admin.css';
import Alpine from 'alpinejs';

const saved = (() => { try { return localStorage.getItem('portail-admin-theme'); } catch { return null; } })();
if (saved) document.documentElement.dataset.theme = saved;
window.adminSetTheme = (name) => {
  document.documentElement.dataset.theme = name;
  try { localStorage.setItem('portail-admin-theme', name); } catch {}
};

window.Alpine = Alpine;
Alpine.start();
