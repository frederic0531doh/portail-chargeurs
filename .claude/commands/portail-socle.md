---
description: Construire le socle métier du Portail des Chargeurs (migrations, modèles, enums, authentification, rôles, seeders, premières routes API)
---

Utilise l'agent `portail-api` pour réaliser l'étape « Socle » de sa fiche, à partir de `docs/portail/domaine.md`, `docs/portail/workflows.md` et `docs/portail/api.md` :

1. Proposer les paquets nécessaires (Sanctum, Fortify, PDF, FCM, OpenAPI) et **attendre l'accord**.
2. `config/portail.php`, langues `fr`/`en`, fuseau d'affichage `Africa/Abidjan`.
3. Toutes les migrations, modèles, enums, factories ; références `BSC-AAAA-NNNNN` ; traits `HasUuid`, `HasStatus`, `HasTranslations`, `LogsActivity`.
4. Authentification (gardes `web` et `sanctum`, inscription chargeur + structure, vérification e-mail, mot de passe), middlewares `shipper` et `staff`, gate `access-admin`, rôles `StaffRole`.
5. Seeders : catalogue des 12 services, super administrateur depuis `.env`, parcs, démonstration (local).
6. API : `/auth/*`, `/me`, `/config`, `/services`, `/devices`, format d'erreur, middlewares (langue, version d'application, maintenance, idempotence).
7. `php artisan migrate:fresh --seed` (demander avant si la base contient des données), `php artisan test`, compte rendu.
