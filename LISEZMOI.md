# Kit Claude Code — Portail des Chargeurs de l'OIC (web, API mobile, admin)

Ce kit installe dans Claude Code **trois agents IA** qui développent ensemble le Portail des Chargeurs dans **un même projet Laravel** :

| Agent | Ce qu'il construit |
| --- | --- |
| **`portail-api`** | Le socle métier (base de données, règles et statuts des 12 services, rôles, notifications) et l'**API REST `/api/v1`** de l'application mobile : authentification par jeton, ressources JSON, notifications push (Firebase), ingestion des positions GPS, paiements, documentation OpenAPI. |
| **`portail-web`** | Le portail web à l'identique de la maquette « version moderne » : **espace invité** (accueil, 12 fiches services, connexion / inscription) et **espace chargeur** connecté (tableau de bord, BSC et DUT, géolocalisation, Bourse de Fret, services de terrain, carte du chargeur, SYSANEV, séminaires, Observatoire). |
| **`portail-admin`** | L'**espace d'administration** `/admin` en Tailwind + DaisyUI : vérification des comptes, instruction des BSC, DUT, fret, convois et alertes, parcs, entrepôt, transit, escorte, cartes, séminaires, Observatoire, contenus de l'espace invité, paiements, assistance, agents, application mobile et paramètres. |

Les trois agents partagent les mêmes règles métier : une demande validée dans l'admin apparaît validée sur le web **et** dans l'application mobile, avec une notification.

## 1. Installation

1. Décompressez le kit et copiez son contenu **à la racine du projet Laravel** (à côté de `composer.json`). Le dossier `.claude` est masqué sur Mac et Linux : vérifiez qu'il est bien copié. Si le projet a déjà un `CLAUDE.md`, ajoutez celui du kit à la fin.
2. Dans `.env` : base de données, `APP_URL`, mail, et `PORTAIL_ADMIN_EMAIL=` / `PORTAIL_ADMIN_PASSWORD=` (premier super administrateur).
3. Ouvrez le projet dans Claude Code et tapez `/agents` : vous devez voir **portail-api**, **portail-web** et **portail-admin**.

## 2. Ordre de travail

| Étape | Commande | Résultat |
| --- | --- | --- |
| 1 | `/portail-socle` | Base de données complète, authentification, rôles, catalogue des 12 services, compte admin, premières routes API |
| 2 | `/portail-fondation` | Styles de la maquette, layouts, en-tête, pied de page, menu latéral, composants |
| 3 | `/admin-fondation` | Tailwind + DaisyUI, connexion des agents, layout admin, tableau de bord |
| 4 | Pour chaque service, dans cet ordre : `/portail-module <module>` → `/portail-page <écran>` → `/admin-module <module>` | Le service complet : règles + API mobile, écran web, instruction dans l'admin |

Ordre conseillé des services : Comptes chargeurs → BSC → DUT → Services de terrain (parcs, escorte, entrepôt, transit) → Convois et géolocalisation → Bourse de Fret → Carte du chargeur → Séminaires → Observatoire → Paiements → Notifications → Assistance. Les écrans de l'espace invité (`/portail-page Accueil`, `"Fiche service"`, `Connexion`) peuvent être faits dès l'étape 2.

Pour une retouche ciblée : « Avec l'agent portail-web, … », « Avec l'agent portail-api, … » ou « Avec l'agent portail-admin, … ».

## 3. Application mobile

L'application mobile (Flutter, React Native ou native) se branche sur `/api/v1`, décrite dans `docs/portail/api.md` et `docs/portail/openapi.yaml` (spécification générée depuis le code au fil des modules). Points prévus pour le mobile : jeton par appareil, brouillons hors connexion sans doublon, clé d'idempotence, version minimale imposée, notifications push, téléchargements par lien temporaire, suivi des convois toutes les 30 secondes. Ce kit ne contient pas d'agent pour l'application mobile elle-même.

## 4. Contenu du kit

| Emplacement | Contenu |
| --- | --- |
| `.claude/agents/` | `portail-api.md`, `portail-web.md`, `portail-admin.md` |
| `.claude/commands/` | `/portail-socle`, `/portail-module`, `/portail-fondation`, `/portail-page`, `/admin-fondation`, `/admin-module` |
| `CLAUDE.md` | Règles communes, lues automatiquement par Claude Code |
| `docs/portail/domaine.md` | Contrat de données : comptes et rôles, 12 services, tables, conventions |
| `docs/portail/workflows.md` | Statuts et transitions de chaque démarche |
| `docs/portail/api.md`, `openapi.yaml` | API v1 de l'application mobile |
| `docs/portail/ecrans.md` | Écrans web, routes, vues, composants |
| `docs/portail/admin.md` | Modules de l'espace d'administration |
| `docs/portail/maquette/` | La maquette complète (13 fichiers `.dc.html`, styles, index du canevas) |
| `docs/portail/asset-map.json` | Images de la maquette → fichiers du projet |
| `docs/portail/exemples/vite.config.js` | Configuration Vite à deux entrées |
| `resources/css/portail.css`, `resources/css/portail/` | Styles du portail repris de la maquette |
| `resources/css/admin.css`, `resources/js/admin.js`, `resources/js/portail.js` | Points de départ des deux interfaces |
| `public/images/portail/` | Logos OIC (blanc, couleur), favicon, photos, logos AFAQ ISO 9001 et 27001 |

## 5. À fournir par l'OIC

Tarifs et délais de chaque service, pièces exigées (BSC, inscription, terrain), format des numéros de carte du chargeur, prestataire de paiement, mode d'intégration GUCE et SYSANEV, prestataire GPS / boîtiers des camions, capacités et horaires des parcs, délais cibles de traitement, modèles de documents (BSC, DUT, carte, reçus, attestations), comptes Firebase pour les notifications, liste des agents et de leurs rôles, motif « transports » du design system (fond de certaines sections).
