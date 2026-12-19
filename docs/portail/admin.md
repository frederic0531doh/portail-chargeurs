# Espace d'administration du portail — `/admin`

Back-office des agents de l'OIC : vérifier les comptes, **instruire les demandes** des chargeurs, piloter les services de terrain et la géolocalisation, publier les contenus de l'espace invité et administrer le portail (y compris l'application mobile).

Pile : Blade + Alpine.js + **Tailwind CSS v4 + DaisyUI v5**, entrée Vite séparée (`resources/css/admin.css`, `resources/js/admin.js`), thèmes `oic` (clair) et `oic-dark`. Rôles : voir `domaine.md` §1. Statuts et transitions : `workflows.md`.

## Structure

- Layout `drawer lg:drawer-open` : barre latérale bleu nuit avec logo blanc, menu groupé n'affichant que les entrées autorisées (`@can`) et des **badges de file d'attente** (nombre de dossiers à traiter) ; barre supérieure avec fil d'Ariane, recherche globale par référence (BSC-…, DUT-…, CV-…), thème clair/sombre, notifications, compte.
- Chaque module d'instruction suit le même gabarit : **file d'attente** (onglets par statut avec compteurs, filtres, tri par ancienneté, sélection multiple) → **fiche dossier** en deux colonnes (à gauche : données, pièces avec aperçu PDF/image et statut par pièce, historique `status_histories` en `timeline` ; à droite : panneau d'actions selon les transitions autorisées, assignation, note interne, messages au chargeur).
- Toute action passe par l'action métier du domaine, demande un motif quand le chargeur doit être informé (refus, complément), écrit le journal et notifie le chargeur (base, e-mail, push).

## Menu et modules

| Groupe | Module | URL | Rôles | Contenu |
| --- | --- | --- | --- | --- |
| — | Tableau de bord | `/admin` | tous | `stats` : comptes à vérifier, BSC à instruire, demandes de terrain du jour, convois en alerte, tickets ouverts ; « Mes dossiers assignés » ; graphique des demandes par service sur 30 jours ; alertes convois récentes |
| Chargeurs | Comptes et structures | `/admin/chargeurs` | `account_officer` | File `pending` ; fiche structure (NCC, RCCM, pièces, membres, historique) ; valider / refuser (motif) / suspendre ; se connecter « en lecture » à l'espace du chargeur (journalisé, sur accord de l'OIC) |
| Chargeurs | Cartes du chargeur | `/admin/cartes` | `account_officer` | Émission, renouvellements, cartes expirant sous 60 jours, suspension, PDF |
| Plateformes | BSC | `/admin/bsc` | `bsc_officer` | Instruction : prendre en charge, vérifier chaque pièce, demander un complément, valider, refuser ; transmission GUCE (connecteur) ; PDF |
| Plateformes | DUT | `/admin/dut` | `dut_officer` | Consultation, recherche par immatriculation, annulation sur demande, QR code |
| Plateformes | Bourse de Fret | `/admin/fret` | `freight_manager` | Offres et capacités publiées, modération (masquer avec motif), propositions, statistiques (offres, taux d'attribution) |
| Plateformes | Convois et géolocalisation | `/admin/convois` | `fleet_supervisor` | Carte de suivi en direct (tous convois), file des **alertes** (arrêt prolongé, sortie de corridor) à acquitter, points de contrôle et zones (geofencing), véhicules et boîtiers GPS, clients de télématique |
| Plateformes | SYSANEV | `/admin/sysanev` | `super_admin` | Paramètres d'intégration (lien, authentification unique, clés), selon le mode retenu |
| Terrain | Parcs de stationnement | `/admin/terrain/parcs` | `field_officer` | Parcs (capacité, horaires), réservations du jour, **entrée / sortie** des camions (mise à jour de l'occupation), historique |
| Terrain | Entrepôt réel sous douane | `/admin/terrain/entrepot` | `field_officer` | Demandes, lots en stock, sorties fractionnées |
| Terrain | Transit | `/admin/terrain/transit` | `field_officer` | Demandes IM 7, planification du transfert |
| Terrain | Escorte | `/admin/terrain/escorte` | `field_officer` | Demandes, **planning** des missions (vue semaine), équipe affectée, rapport de mission, lien au convoi |
| Accompagnement | Séminaires | `/admin/seminaires` | `training_officer` | Sessions, inscriptions, présence, attestations PDF, export CSV |
| Accompagnement | Observatoire | `/admin/observatoire` | `editor` | Publications (bulletins, études), indicateurs (saisie ou import CSV avec aperçu) |
| Contenus | Fiches services | `/admin/services` | `editor` | Les 12 fiches : textes FR/EN, étapes, pièces à fournir, FAQ, documents, ordre, publication |
| Contenus | Avis et informations | `/admin/avis` | `editor` | Avis datés (information, maintenance, formation, alerte), option « envoyer en notification push » avec ciblage (tous, profil, structure) |
| Contenus | Documents | `/admin/documents` | `editor` | Procédures, guides, formulaires |
| Relation | Assistance | `/admin/tickets` | `support` | Tickets, fil de messages, notes internes, statuts |
| Relation | Notifications | `/admin/notifications` | `super_admin`, `editor` | Envoi ciblé (push, e-mail), historique d'envoi |
| Finances | Paiements | `/admin/paiements` | `finance` | Transactions, statut prestataire, reçus, remboursements, export comptable |
| Administration | Agents OIC | `/admin/agents` | `super_admin` | Comptes `staff`, rôles cumulables, activation, réinitialisation de la double authentification |
| Administration | Application mobile et API | `/admin/api` | `super_admin` | Version minimale de l'application, appareils enregistrés, jetons actifs (révocation), clients machine (télématique, partenaires), statistiques d'appels |
| Administration | Paramètres | `/admin/parametres` | `super_admin` | Coordonnées, liens externes (GUCE, SYSANEV), seuils (arrêt prolongé, rétention GPS), mode maintenance, tarifs [à fournir] |
| Administration | Journal d'activité | `/admin/journal` | `super_admin` | Filtres par agent, canal (web, API, admin), objet ; détail avant → après |

## Exigences

- Connexion distincte `/admin/connexion`, réservée aux `type = staff`, **double authentification obligatoire** pour les agents (proposer `laravel/fortify` 2FA, sur accord).
- Délais de traitement visibles : ancienneté de chaque dossier, couleur quand le délai cible est dépassé (délais cibles à fournir par l'OIC).
- Exports CSV/Excel des listes (proposer `maatwebsite/excel` ou `spatie/simple-excel`, sur accord).
- Responsive : utilisable sur tablette par les agents de terrain (entrées/sorties de parc, escorte).
- Tests de fonctionnalité pour chaque transition et chaque rôle (un `field_officer` ne voit pas les BSC, etc.).

## Ordre conseillé

1. Fondation admin (`/admin-fondation`) → 2. Comptes et structures → 3. BSC → 4. Services de terrain (parcs, escorte, puis entrepôt et transit) → 5. Convois → 6. DUT → 7. Bourse de Fret → 8. Fiches services, avis, documents → 9. Cartes du chargeur → 10. Séminaires, Observatoire → 11. Assistance, paiements → 12. Agents, application mobile et API, paramètres, journal.
