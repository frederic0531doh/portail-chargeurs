// Exemple à fusionner avec la configuration existante : deux entrées séparées.
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
  plugins: [
    tailwindcss(), // ne traite que les fichiers qui importent Tailwind (admin.css)
    laravel({
      input: [
        'resources/css/portail.css', 'resources/js/portail.js', // agent portail-web
        'resources/css/admin.css', 'resources/js/admin.js',     // agent portail-admin
      ],
      refresh: true,
    }),
  ],
});
