---
description: Développer un module métier et son API mobile (BSC, DUT, Bourse de Fret, Convois, Services de terrain, Carte du chargeur, Séminaires, Paiements, Notifications, Assistance…)
argument-hint: <module, ex. BSC, "Services de terrain", Convois>
---

Utilise l'agent `portail-api` pour développer le module **$ARGUMENTS** : données manquantes, enum de statut, une action métier par transition (`docs/portail/workflows.md`), policy, événements et notifications (base, e-mail, push), puis les points d'accès `/api/v1` de `docs/portail/api.md` avec ressources, `FormRequest` et tests (succès, validation, accès croisé entre structures, transition impossible, idempotence). Mets à jour l'OpenAPI. Termine en listant ce que `portail-web` et `portail-admin` peuvent brancher.
