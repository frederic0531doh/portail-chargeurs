# Contrat de données du Portail des Chargeurs

Ce document est **la référence commune** des trois agents. Toute table, colonne, statut ou rôle ajouté passe d'abord ici (section « Journal des évolutions », en bas).

| Agent | Rôle vis-à-vis des données |
| --- | --- |
| `portail-api` | **Propriétaire du domaine** : migrations, modèles, enums, actions métier (`app/Actions`), policies, événements, notifications, seeders, et l'API mobile `/api/v1`. |
| `portail-web` | Utilise les modèles et **appelle les mêmes actions métier** (pas l'API HTTP) pour l'espace invité et l'espace chargeur en Blade. |
| `portail-admin` | Utilise les modèles et les actions métier pour l'instruction des demandes et la gestion du portail dans `/admin`. |

Une règle métier (changement de statut, calcul, contrôle) n'existe **qu'à un seul endroit** : une classe d'action dans `app/Actions/<Module>/`. Le web, l'API et l'admin l'appellent ; aucun contrôleur ne modifie un statut lui-même.

## Conventions

1. Tables et colonnes en anglais, `snake_case` ; libellés d'interface en français (et anglais via `lang/`).
2. Clés primaires `id` (bigint) + colonne `uuid` exposée dans l'API et les URL (jamais l'`id` interne).
3. Références métier lisibles générées à la création : `BSC-AAAA-NNNNN`, `DUT-AAAA-NNNNN`, `FRET-AAAA-NNNNN`, `CV-NNNN`, `PARC-…`, `ERD-…`, `TRS-…`, `ESC-…`, `TCK-…`. Générateur unique `App\Support\Reference::next('BSC')` (séquence par année, verrou en base).
4. Montants en **francs CFA entiers** (`amount_xof` bigint) ; devises étrangères en `decimal(15,2)` + `currency` (ISO 4217).
5. Dates en UTC en base, affichées en `Africa/Abidjan`. Format API ISO 8601.
6. Statuts = enums PHP adossés à des chaînes (`app/Enums`), avec `label()` traduit et `color()` pour les badges. Les transitions autorisées sont décrites dans `workflows.md` et vérifiées par l'action (exception `InvalidTransition`).
7. Historique : chaque changement de statut écrit une ligne dans `status_histories` (polymorphe : `subject_type`, `subject_id`, `from`, `to`, `comment`, `user_id`, `created_at`).
8. Fichiers : disque `private` pour toutes les pièces des chargeurs (téléchargement par URL signée temporaire), disque `public` pour les contenus publiés (fiches, publications, images).
9. `SoftDeletes` sur les demandes et contenus ; aucune suppression définitive par l'interface.
10. Contenus traduisibles : colonnes `*_fr` / `*_en`, trait `HasTranslations` (`$model->t('title')`, repli sur le français).

## 1. Comptes, structures et rôles

| Modèle / table | Colonnes principales | Notes |
| --- | --- | --- |
| `User` / `users` | `uuid`, `name`, `email` unique, `phone`, `password`, `locale` (`fr`/`en`), `is_active`, `last_login_at`, `two_factor_*` (facultatif pour un chargeur, obligatoire pour un agent), `terms_accepted_at` et `terms_version` (conditions d’utilisation acceptées à l’inscription), `type` (`shipper` = chargeur, `staff` = agent OIC) | Un seul modèle pour le web, l'API et l'admin. |
| `Organization` / `organizations` | `uuid`, `legal_name` (raison sociale), `profile` (enum `ShipperProfile` : `importer`, `exporter`, `forwarder` transitaire/commissionnaire, `carrier` transporteur, `shipping_agent` consignataire, `other`), `ncc` (n° de compte contribuable) unique, `rccm`, `address`, `city`, `phone`, `email`, `verification_status` (`pending`, `verified`, `rejected`, `suspended`), `verified_at`, `verified_by`, `rejection_reason` | La « structure » du chargeur. |
| `organization_user` (pivot) | `organization_id`, `user_id`, `role` (`owner`, `manager`, `agent`), `invited_at`, `accepted_at` | Plusieurs utilisateurs par structure (« 3 comptes rattachés »). |
| `OrganizationDocument` / `organization_documents` | `organization_id`, `kind` (`ncc`, `rccm`, `id_representative`, `other`), `path` (privé), `status` (`pending`, `accepted`, `rejected`), `reviewed_by`, `comment` (motif du refus, lu par le chargeur), `original_name` (assaini), `mime_type`, `size`, `reviewed_at`, `deleted_at` (pièce retirée ou remplacée) | Pièces de vérification du compte. |
| `OrganizationInvitation` / `organization_invitations` | `uuid`, `organization_id`, `email`, `role`, `token_hash` (SHA-256, unique ; effacé à la fin de l'invitation), `locale`, `invited_by`, `expires_at`, `accepted_at`, `accepted_by`, `cancelled_at` | Invitation d'un membre. Le jeton n'existe en clair que dans l'e-mail. |
| `Device` / `devices` | `user_id`, `platform` (`ios`, `android`), `push_token` (FCM), `app_version`, `last_seen_at` | Appareils mobiles enregistrés (notifications push). |

Rôles des **agents OIC** (`type = staff`), enum `App\Enums\StaffRole`, cumulables (table `staff_roles` : `user_id`, `role`) :

| Rôle | Périmètre dans l'admin |
| --- | --- |
| `super_admin` | Tout, y compris utilisateurs, rôles et paramètres |
| `account_officer` | Vérification des comptes chargeurs et des cartes du chargeur |
| `bsc_officer` | Instruction des BSC |
| `dut_officer` | Suivi des DUT |
| `freight_manager` | Modération de la Bourse de Fret |
| `fleet_supervisor` | Géolocalisation des convois, alertes |
| `field_officer` | Parcs, entrepôt réel sous douane, transit, escorte |
| `training_officer` | Séminaires de formation |
| `editor` | Fiches services, avis, documents, FAQ, Observatoire |
| `support` | Tickets d'assistance |
| `finance` | Paiements et reçus |

Côté chargeur, les droits dépendent du rôle dans la structure : `owner` (tout, gestion des membres), `manager` (toutes les démarches), `agent` (créer des brouillons et suivre ; la soumission et le paiement demandent `manager` ou `owner` — à confirmer par l'OIC).

Règles de la structure :

- **Coordonnées** (`address`, `city`, `phone`, `email`) : modifiables par `owner` et `manager`, sans nouvelle vérification, sauf structure suspendue.
- **Informations contrôlées** (`legal_name`, `profile`, `ncc`, `rccm`, constante `Organization::CONTROLLED`) : `pending` = figées pendant le contrôle ; `rejected` = corrigées par `ResubmitOrganization` (`owner`, `manager`) ; `verified` = modifiables par `owner` seulement, avec une confirmation explicite, et **la structure repasse aussitôt à `pending`** (`ChangeOrganizationIdentity`) ; `suspended` = figées. Une valeur non contrôlée par l'OIC n'est donc jamais portée par une structure vérifiée. En attendant la nouvelle vérification : ni envoi, ni paiement ; les dossiers déjà envoyés restent instruits. Décision à confirmer.
- **Vérification sur ce qui a été lu** : `VerifyOrganization` reçoit l'empreinte des informations affichées à l'agent (`Organization::controlledFingerprint()`) et refuse si elles ont changé depuis (`organization.outdated`).
- **Pièces** : vues et gérées par `owner` et `manager` (une pièce d'identité n'est pas montrée à un `agent`) ; PDF, JPG ou PNG, 10 Mo, 20 pièces au plus par structure. Ajout, remplacement et retrait fermés pendant une suspension. Une pièce `accepted` ne se retire ni ne se remplace : on en ajoute une autre. **Pièces obligatoires : [à fournir] par l'OIC** ; aucune n'est exigée aujourd'hui, ni par le renvoi, ni par la vérification.
- **Contrôle d'une pièce** (`account_officer`, `super_admin`) : structure `pending`, ou pièce `pending` d'une structure `verified`. Un refus exige un motif. `accepted ⇄ rejected` tant que la structure est `pending`.
- **Membres** : gérés par `owner`. Il reste toujours au moins un titulaire actif (compte actif, e-mail vérifié). Un titulaire ne se retire pas lui-même : il quitte la structure.
- **Invitation** : valable `portail.organization.invitation_ttl_days` (7 jours), usage unique, liée à l'adresse invitée. Un renvoi crée un nouveau lien et annule le précédent. Une adresse déjà inscrite se connecte avant d'accepter ; une adresse nouvelle crée son compte (mot de passe, conditions d'utilisation), e-mail considéré comme vérifié puisque le lien y a été reçu. Inscriptions fermées = pas de nouveau compte par invitation. Un agent OIC ne peut pas accepter. L'inviteur reçoit la même réponse dans tous les cas. Limites : 10 envois par heure et par structure, 3 par jour et par adresse. Les invitations ouvertes d'un titulaire retiré, parti ou rétrogradé sont annulées. Une invitation close est effacée après 30 jours.
- **Retrait et départ** : accès à la structure perdu aussitôt. Si le compte n'a plus aucune structure, ses sessions, jetons et appareils sont supprimés ; sinon ils restent, pour ses autres structures. Les dossiers créés restent à la structure, avec leur auteur.

## 2. Catalogue public (espace invité)

| Modèle / table | Colonnes | Utilisé par |
| --- | --- | --- |
| `Service` / `services` | `slug` (`bsc`, `dut`, `fret`, `geolocalisation`, `parcs`, `entrepot-sous-douane`, `transit`, `escorte`, `carte-chargeur`, `sysanev`, `seminaires`, `observatoire`), `code` (sigle : BSC, DUT, FRET, GEO, PARC, ERD, TRANSIT, ESC, CARTE, SYSANEV, FORM, OTL), `category` (`online`, `field`, `support`), `title_fr/en`, `summary_fr/en`, `body_fr/en` (à quoi ça sert), `audience_fr/en`, `access_note_fr/en` (« Demande : compte requis »), `requires_account` bool, `icon`, `cover_path`, `fee_note`, `delay_note`, `position`, `is_published` | Accueil (grille des 12 services), fiche service |
| `ServiceStep` / `service_steps` | `service_id`, `position`, `title_fr/en`, `text_fr/en`, `requires_account` bool | « Comment l'obtenir » |
| `ServiceRequirement` / `service_requirements` | `service_id`, `label_fr/en`, `is_mandatory`, `document_kind` nullable (type de pièce contrôlé à la soumission : `BscDocumentKind` pour la fiche `bsc`) | « Pièces à fournir » |
| `Faq` / `faqs` | `service_id` nullable, `question_fr/en`, `answer_fr/en`, `position`, `is_published` | Questions fréquentes |
| `Document` / `documents` | `service_id` nullable, `title_fr/en`, `kind` (`procedure`, `guide`, `form`, `regulation`), `path`, `size`, `is_published` | Documents à télécharger |
| `Notice` / `notices` | `kind` (`info`, `maintenance`, `training`, `alert`), `title_fr/en`, `body_fr/en`, `starts_at`, `ends_at`, `is_published`, `push_sent_at` | « Avis et informations », bannière de maintenance, notification push |
| `Setting` / `settings` | `key`, `value` JSON | Coordonnées, liens externes (GUCE, SYSANEV), version minimale de l'application mobile, mode maintenance |

## 3. Plateformes en ligne

### BSC — Bordereau de Suivi de Cargaison

| Table | Colonnes |
| --- | --- |
| `bsc_requests` | `uuid`, `reference`, `organization_id`, `created_by`, `status` (voir `workflows.md`), `vessel_name`, `voyage_number`, `bill_of_lading`, `port_of_loading` (code UN/LOCODE), `port_of_discharge`, `eta`, `shipper_name`, `consignee_name`, `goods_description`, `hs_code`, `packaging` (`container_20`, `container_40`, `bulk`, `breakbulk`), `containers_count`, `container_numbers` JSON, `gross_weight_kg`, `fob_value` decimal, `currency`, `amount_xof` (frais), `submitted_at`, `validated_at`, `validated_by`, `rejection_reason`, `guce_reference`, `pdf_path`, `assigned_to` (agent instructeur), `fee_decision` (`charged`, `waived` ; `null` = pas encore décidé), `fee_decided_at`, `fee_decided_by`, `complement_reason` (dernier complément demandé, effacé au renvoi), `guce_status` (`pending`, `simulated`, `sent`, `failed` ; `null` = rien à transmettre), `guce_sent_at` |
| `bsc_documents` | `uuid`, `bsc_request_id`, `kind` (`bill_of_lading`, `commercial_invoice`, `other`), `path`, `original_name` (assaini), `mime_type`, `size`, `status` (`pending`, `accepted`, `rejected`), `comment` (motif du refus, lu par le chargeur), `reviewed_by`, `reviewed_at`, `deleted_at` (pièce retirée) |

Règles du BSC :

- **Frais** : à la validation, l'agent saisit un montant en XOF (`charged`) ou choisit « sans frais » (`waived`). Aucun montant n'est calculé ni proposé. `amount_xof` n'a de sens qu'avec `fee_decision = charged`. Le chargeur ne modifie jamais ces colonnes.
- **Correction des frais** (`CorrectBscFees`) : seulement en `awaiting_payment` et sans paiement confirmé, par `bsc_officer` ou `super_admin`, avec un motif. L'agent saisit un autre montant, ou « sans frais » : le BSC passe alors aussitôt à `validated`. Un montant identique est refusé ; une correction partie d'un montant qui n'est plus l'actuel aussi. Les paiements en attente du dossier passent à `cancelled`. `fee_decided_by` et `fee_decided_at` désignent la dernière décision. Le chargeur est prévenu du nouveau montant ; **le motif ne lui est jamais montré** : il reste dans `activity_logs`.
- **Pièces exigées** : `service_requirements` de la fiche `bsc`, obligatoires et rattachées à un type de pièce (`document_kind`). Une exigence sans type (« [Autres pièces à confirmer par l'OIC] ») reste `[à fournir]` et n'est pas contrôlée. Lecture : `App\Support\Bsc\RequiredDocuments`.
- **Champs exigés à la soumission** (repères `*` et récapitulatif de la maquette, à confirmer par l'OIC) : navire, connaissement, ports, arrivée prévue, nature de la marchandise, code SH, conditionnement, poids brut, valeur FOB et devise. Définition unique : `App\Support\Bsc\BscFields`.
- **Droits** : `bsc_officer` et `super_admin` instruisent, y compris un dossier confié à un collègue ; aucun autre rôle d'agent, `finance` compris, ne voit un BSC (`finance` voit les paiements). Côté chargeur, tout membre prépare et annule un brouillon ; soumettre, annuler un dossier à compléter et payer demandent `manager` ou `owner`, et une structure vérifiée (sauf pour annuler).
- **Transmission au GUCE vue par le chargeur** : un échec (`failed`) lui est présenté comme « Transmission en cours » (`pending`), sur tous les canaux. Seuls les agents voient l'échec et le relancent (`ResendBscToGuce`). Lecture unique côté chargeur : `BscRequest::guceStatusForShipper()` ; `guce_status` est réservé à l'administration.
- **Refaire une demande** (`DuplicateBscRequest`) : depuis un BSC `rejected` seulement, avec le même droit que la création d'un brouillon. Le nouveau brouillon, avec sa propre référence, ne reprend que les champs de `BscFields` : ni pièces, ni frais, ni paiement, ni décision, ni agent, ni motif, ni historique, ni GUCE, ni dates de traitement. Une arrivée prévue passée (avant aujourd'hui, heure d'Abidjan) et toute valeur que les règles actuelles refusent sont laissées vides : le chargeur les ressaisit, et les champs exigés apparaissent dans les informations manquantes. Le dossier refusé ne change pas. `client_uuid` obligatoire : un double envoi rend le même brouillon.
- **Pas de QR code** sur le BSC : ce contrat n'en prévoit que pour le DUT et la carte du chargeur.

### DUT — Document Unique des Transports

| Table | Colonnes |
| --- | --- |
| `dut_documents` | `uuid`, `reference`, `organization_id`, `created_by`, `status`, `bsc_request_id` nullable, `carrier_name`, `carrier_organization_id` nullable, `tractor_plate`, `trailer_plate`, `driver_name`, `driver_phone`, `driver_license`, `origin`, `destination`, `goods_description`, `weight_kg`, `departure_at`, `arrived_at`, `convoy_id` nullable, `pdf_path`, `qr_token` (vérification sur route) |

### Bourse de Fret électronique

| Table | Colonnes |
| --- | --- |
| `freight_offers` | `uuid`, `reference`, `organization_id` (chargeur), `origin`, `destination`, `goods_type`, `goods_description`, `weight_t` decimal, `truck_type` (`container_carrier`, `flatbed`, `tipper`, `tanker`, `reefer`), `pickup_date`, `closing_at`, `budget_xof` nullable, `status` (`draft`, `open`, `awarded`, `closed`, `expired`, `cancelled`), `awarded_proposal_id` |
| `freight_capacities` | `uuid`, `organization_id` (transporteur), `origin`, `destination` nullable, `truck_type`, `capacity_t`, `trucks_count`, `available_from`, `available_to`, `status` (`open`, `taken`, `expired`) |
| `freight_proposals` | `uuid`, `freight_offer_id`, `organization_id` (transporteur), `price_xof`, `trucks_count`, `message`, `status` (`pending`, `accepted`, `rejected`, `withdrawn`) |

Les coordonnées des parties ne sont visibles qu'aux structures **vérifiées** (`verification_status = verified`).

### Géolocalisation des convois

| Table | Colonnes |
| --- | --- |
| `convoys` | `uuid`, `reference` (`CV-NNNN`), `organization_id`, `origin`, `destination`, `status` (`planned`, `en_route`, `stopped`, `arrived`, `cancelled`), `escorted` bool, `escort_request_id` nullable, `departed_at`, `eta`, `arrived_at`, `progress` (0-100), `last_position_at` |
| `convoy_vehicles` | `convoy_id`, `vehicle_id`, `dut_document_id` nullable |
| `vehicles` | `uuid`, `organization_id`, `plate`, `type`, `tracker_id` (identifiant du boîtier GPS) |
| `vehicle_positions` | `vehicle_id`, `lat` decimal(10,7), `lng` decimal(10,7), `speed_kmh`, `heading`, `recorded_at` — table volumineuse : index (`vehicle_id`, `recorded_at`), purge ou archivage au-delà de `settings.gps_retention_days` |
| `checkpoints` | `uuid`, `name`, `lat`, `lng`, `radius_m`, `kind` (`city`, `control_post`, `border`, `parking`) |
| `convoy_events` | `convoy_id`, `type` (`checkpoint_passed`, `long_stop`, `geofence_exit`, `arrived`), `checkpoint_id` nullable, `data` JSON, `occurred_at` |

La **source des positions** (boîtiers GPS, prestataire de télématique) est à préciser par l'OIC : l'API prévoit un point d'entrée d'ingestion protégé (voir `api.md`).

### SYSANEV

SYSANEV est une plateforme existante de l'OIC. Le portail n'en refait pas le calcul : il offre un **accès authentifié** (lien ou authentification unique) et, si SYSANEV expose une API, la liste des simulations du chargeur. Table de cache facultative `sysanev_simulations` (`organization_id`, `external_id`, `title`, `total_cost_xof`, `created_at_remote`, `url`). Mode d'intégration à confirmer.

## 4. Services de terrain

Une table commune pour les quatre services, avec un détail par type :

| Table | Colonnes |
| --- | --- |
| `field_requests` | `uuid`, `reference`, `organization_id`, `created_by`, `type` (`parking`, `bonded_warehouse`, `transit`, `escort`), `status`, `requested_for` (date/heure souhaitée), `details` JSON (validé par une `FormRequest` propre au type), `bsc_request_id` nullable, `dut_document_id` nullable, `convoy_id` nullable, `assigned_to` (agent OIC), `confirmed_at`, `rejection_reason`, `amount_xof` |
| `parkings` | `uuid`, `name`, `site` (`abidjan_port`, `san_pedro_port`, …), `address`, `lat`, `lng`, `capacity`, `occupied` (mis à jour à l'entrée/sortie), `opening_hours`, `is_active` |
| `parking_stays` | `field_request_id`, `parking_id`, `plate`, `checked_in_at`, `checked_out_at`, `checked_in_by` |
| `escort_missions` | `field_request_id`, `team_label`, `departure_at`, `route` JSON, `status` (`planned`, `in_progress`, `done`), `report` |
| `warehouse_lots` | `field_request_id`, `description`, `weight_t`, `volume_m3`, `entered_at`, `released_at`, `release_batches` JSON (dédouanement fractionné) |

`details` par type : **parking** (`parking_id`, `arrival_at`, `trucks_count`, `plates[]`) ; **bonded_warehouse** (`goods`, `weight_t`, `volume_m3`, `entry_date`, `duration`) ; **transit** (`declaration_number` régime IM 7, `from_location`, `to_warehouse`, `containers_count`) ; **escort** (`from`, `to`, `departure_at`, `vehicles_count`, `goods`).

## 5. Accompagnement

| Table | Colonnes |
| --- | --- |
| `shipper_cards` | `uuid`, `organization_id`, `number` unique (format à fournir par l'OIC), `status` (`pending`, `active`, `expiring`, `expired`, `suspended`), `issued_at`, `expires_at`, `amount_xof`, `pdf_path`, `qr_token` |
| `seminar_sessions` | `uuid`, `kind` (`seminar`, `workshop`, `conference`), `title_fr/en`, `description_fr/en`, `city`, `venue`, `starts_at`, `ends_at`, `capacity`, `fee_xof`, `is_published` |
| `seminar_registrations` | `seminar_session_id`, `organization_id`, `participant_name`, `participant_email`, `participant_phone`, `status` (`pending`, `confirmed`, `attended`, `cancelled`), `certificate_path` |
| `observatory_publications` | `uuid`, `kind` (`bulletin`, `study`, `report`), `title_fr/en`, `summary_fr/en`, `path`, `published_at`, `is_public` |
| `indicators` | `mode` (`maritime`, `port`, `road`), `key`, `label_fr/en`, `unit`, `period` (`YYYY-MM`), `value` decimal, `source` |

## 6. Transverse

| Table | Colonnes |
| --- | --- |
| `payments` | `uuid`, `organization_id`, `payable_type`, `payable_id` (BSC, carte, terrain, séminaire), `amount_xof`, `provider` (prestataire à définir), `provider_reference`, `status` (`pending`, `paid`, `failed`, `cancelled`, `refunded`), `paid_at`, `receipt_path`, `idempotency_key` unique, `created_by`, `checkout_url` (page du prestataire), `paid_key` unique (renseignée au paiement : un seul paiement confirmé par dossier) |
| `tickets` | `uuid`, `reference`, `organization_id` nullable (invité possible), `user_id` nullable, `name`, `email`, `phone`, `service_id` nullable, `subject`, `body`, `status` (`received`, `in_progress`, `resolved`, `closed`), `assigned_to` |
| `ticket_messages` | `ticket_id`, `user_id` nullable, `body`, `is_internal` |
| `notifications` (Laravel) | notifications en base (centre de notifications web et mobile) |
| `status_histories` | voir Conventions §7 |
| `activity_logs` | `user_id`, `action`, `subject_type`, `subject_id`, `changes` JSON, `ip_hash`, `channel` (`web`, `api`, `admin`), `created_at` |
| `api_clients` | `name`, `kind` (`mobile_app`, `telemetry`, `partner`), `token_hash`, `abilities` JSON, `is_active` (clients machine : télématique GPS, partenaires) |

Règles des paiements :

- Le montant vient toujours du dossier. À la confirmation, le montant annoncé doit être celui du paiement **et** le montant dû du dossier à cet instant.
- `cancelled` : paiement annulé par l'OIC parce que le montant dû a changé. Il ne peut plus être confirmé et sa page ne s'ouvre plus. Un échec annoncé ensuite par le prestataire est sans effet.
- **Argent reçu mais non appliqué** : quand le prestataire annonce un paiement réussi que le portail refuse (paiement annulé ou échoué, dossier déjà payé, montant différent, plus rien à payer), le dossier ne change pas. Le refus est inscrit au journal (`payment.refused`) et les agents `finance` et `super_admin` actifs sont prévenus, pour régularisation. Un même résultat rejoué n'est inscrit et signalé qu'une fois. Le signalement part avec l'inscription au journal, ou pas du tout : après une panne, le rejeu le refait.

## Données d'exemple

`database/seeders/DemoSeeder.php` (environnement local uniquement) crée la structure « Société Démo SA » (importateur, vérifiée), l'utilisatrice Aminata Koné, et les dossiers visibles dans la maquette (BSC-2026-04812, DUT-2026-11873, convois CV-0412 / CV-0415 / CV-0398, offres de fret, demandes de terrain). `CatalogSeeder` crée les 12 services avec les textes de la maquette, en production comme en local.

## Journal des évolutions

| Date | Agent | Changement |
| --- | --- | --- |
| (création) | — | Version initiale du contrat |
| 2026-12-19 | `portail-web` | Fondation web livrée avec des données d'exemple (`app/Http/Controllers/Portail/Support/DemoData.php`, repères `TODO portail-api`). Aucune table ni colonne ajoutée. **Besoins** ci-dessous, à traiter par `portail-api`. |
| 2026-12-19 | `portail-web` | Besoin — `color()` des enums de statut : le portail attend `ok`, `wait`, `info` ou `draft` (toute autre valeur donne la pastille neutre). À concilier avec l'admin, qui en tire ses classes `badge-*`. |
| 2026-12-19 | `portail-web` | Besoin — authentification : routes d'envoi (connexion, inscription, mot de passe, renvoi de vérification) et `logout` en POST. Les pages `login`, `register`, `password.request` et `verification.notice` existent déjà dans `routes/web.php` : avec Fortify, régler `'views' => false`. La page `password.reset` reste à créer par `portail-web`. |
| 2026-12-19 | `portail-web` | Besoin — `User` doit implémenter `MustVerifyEmail` : sans cela, le middleware `verified` laisse passer tout compte connecté. Middleware `shipper` à ajouter au groupe `/espace`. |
| 2026-12-19 | `portail-web` | Besoin — modèles `Service` (`slug`, `icon` = clé de `<x-portail.icon>` : `bsc`, `dut`, `fret`, `geo`, `parc`, `erd`, `transit`, `esc`, `carte`, `sysanev`, `form`, `otl`), `Notice`, liaisons par `uuid`, policies `view`, recherche globale des dossiers d'une structure, compteurs du menu, notifications non lues, structure courante de l'utilisateur. |
| 2026-12-19 | `portail-web` | Besoin — recherche par `qr_token` (DUT, carte) et action de création de ticket invité. Coordonnées et liens externes lus dans `settings`. |
| 2026-12-19 | `portail-web` | Information — langue portée par l'URL : préfixe `/en` traité par `App\Http\Middleware\LocalizePortail` (mêmes noms de route), hors `/api` et `/admin`. `locale.switch` devra aussi enregistrer `users.locale`. |
| 2026-12-19 | `portail-api` | Socle — tables techniques ajoutées : `reference_sequences` (`prefix`, `year`, `last_number` ; unique `prefix`+`year`, `year` = 0 pour `CV-NNNN`), `idempotency_keys` (`scope`, `key`, `request_hash`, `status_code`, `response` chiffrée, `locked_at`, `expires_at`), `one_time_codes` (`user_id`, `purpose` : `email_verification` ou `password_reset`, `code_hash`, `attempts`, `expires_at`), `personal_access_tokens` (Sanctum). Aucune table `passkeys` : la fonction n'est pas activée. |
| 2026-12-19 | `portail-api` | `devices` : `push_token` unique et `access_token_id` (jeton Sanctum ; l'appareil est supprimé avec son jeton, donc plus aucun push après une déconnexion). |
| 2026-12-19 | `portail-api` | `client_uuid` (nullable, unique par structure) sur `bsc_requests`, `dut_documents`, `freight_offers` et `field_requests`, demandé par `api.md` (hors connexion). |
| 2026-12-19 | `portail-api` | `uuid` ajouté à `organization_documents`, `bsc_documents`, `documents`, `notices`, `seminar_registrations` et `services`, exposés par l'API ; `original_name` sur `organization_documents`. |
| 2026-12-19 | `portail-api` | Valeurs inconnues admises (`null` = `[à fournir]`) : `parkings.capacity`, `address`, `lat`, `lng`, `opening_hours`, `seminar_sessions.fee_xof`, `shipper_cards.number` et `amount_xof`. |
| 2026-12-19 | `portail-api` | `activity_logs.channel` accepte aussi `system` (tâches planifiées, files, commandes). Types polymorphes stockés sous un alias court (`bsc_request`, `organization`…), jamais le nom de classe. |
| 2026-12-19 | `portail-api` | Statuts : `color()` ne renvoie que `ok`, `wait`, `info` ou `draft`. Refus, suspension et échec donnent `wait` ; annulé, clôturé et expiré donnent `draft`. **À prévoir pour l'admin** : une valeur `error` pour les refus et les échecs, à ajouter d'un commun accord avec `portail-web`. |
| 2026-12-19 | `portail-api` | Transitions précisées : BSC `in_review → validated` (frais non exigés), convoi `en_route → arrived` et `stopped → arrived`, capacité de fret `open → taken` ou `expired`, mission d'escorte `planned → in_progress → done`. |
| 2026-12-19 | `portail-api` | Connexion par **e-mail seulement** pour l'instant (champ API `login`, champ web `email`) : le « numéro de compte chargeur » de la maquette n'est défini nulle part. À préciser par l'OIC. |
| 2026-12-19 | `portail-api` | Structure active = première structure acceptée de l'utilisateur (`User::currentOrganization()`). Le choix entre plusieurs structures n'est pas prévu au contrat. |
| 2026-12-19 | `portail-api` | `settings` : valeurs par défaut dans `config/portail.php` (`settings`), remplacées par les lignes de la table. Clés : `mobile_min_version`, `mobile_update_urls`, `maintenance`, `long_stop_minutes`, `gps_retention_days`, `contact`, `links`. |
| 2026-12-19 | `portail-api` | Socle livré — besoins de `portail-web` traités : `MustVerifyEmail`, alias `shipper` sur `/espace`, `logout`, modèles `Service` et `Notice`, policies `view`, `users.locale` (enregistré par le middleware `RememberUserLocale`, sans changer `LocaleController`). Routes POST ou PUT (`config/fortify.php`) : `login.store`, `logout`, `register.store`, `password.email`, `password.update`, `verification.send`, `user-profile-information.update`, `user-password.update`. Restent dus par les modules : recherche globale, compteurs du menu, recherche par `qr_token`, ticket invité. |
| 2026-12-19 | `portail-api` | À créer par `portail-web` : page `password.reset` à l'adresse `/reinitialiser-mot-de-passe/{token}` (déjà utilisée par l'e-mail). À créer par `portail-admin` : pages `password.confirm` et `two-factor.login`, et `POST /admin/connexion` vers `AuthenticatedSessionController@store` de Fortify (les agents sont refusés sur `/connexion`). |
| 2026-12-19 | `portail-admin` | Fondation de l’administration livrée. Aucune table, colonne, action ni policy ajoutée. Permissions `admin.<module>` (`App\Support\Admin\AdminModule`, d’après `admin.md`) pour le menu, les badges et les routes ; les dossiers restent protégés par les policies. Pages `two-factor.login` (`/double-authentification`) et `password.confirm` (`/confirmer-mot-de-passe`) créées, communes à tous les comptes. |
| 2026-12-19 | `portail-admin` | Besoin — convois : acquittement des alertes (`convoy_events.acknowledged_at`, `acknowledged_by`, action et policy). Sans cela, le tableau de bord compte les alertes des dernières 24 heures et le menu n’a pas de badge « Convois ». |
| 2026-12-19 | `portail-admin` | Besoin — BSC : agent instructeur (`bsc_requests.assigned_to`), pour « Mes dossiers assignés ». Seuls `field_requests` et `tickets` ont cette colonne. |
| 2026-12-19 | `portail-admin` | Besoin — policies d’instruction : `OrganizationPolicy::review` est la seule permission d’action d’un agent. Chaque module doit fournir les siennes (BSC, terrain, cartes, séminaires, tickets, paiements…) et l’action de contrôle d’une pièce (`organization_documents`, `bsc_documents`). |
| 2026-12-19 | `portail-admin` | Besoin — agents : action de réinitialisation de la double authentification par un super administrateur (perte du téléphone et des codes de secours), et journalisation de l’activation, de l’usage d’un code de secours et du renouvellement des codes. |
| 2026-12-19 | `portail-admin` | Besoin — sécurité : `/docs/api` (Scramble) s’ouvre à un super administrateur connecté sans double authentification confirmée ; y ajouter `App\Http\Middleware\Admin\EnsureTwoFactorConfirmed` ou l’équivalent dans la gate `viewApiDocs`. Un agent désactivé est renvoyé vers `/connexion` (chargeurs) au lieu de `/admin/connexion` (`RejectsDisabledAccounts`). |
| 2026-12-19 | `portail-admin` | Besoin — mot de passe oublié d’un agent : l’e-mail mène à la page `password.reset` de `portail-web`, puis à `/connexion`, où les agents sont refusés. Parcours agent à décider. |
| 2026-12-19 | `portail-web` | Accueil livré avec les vraies données (`Service::published()`, `Notice::current()`, `settings.contact`, `settings.links`). Aucune table, colonne, action ni policy ajoutée. L’en-tête, le pied de page et `/aide` lisent aussi `settings`. La fiche service utilise encore `DemoData`, jusqu’à son intégration. |
| 2026-12-19 | `portail-web` | Besoin — ticket invité : action de création sans compte (avec protection contre les envois abusifs). En attendant, l’accueil affiche les coordonnées à la place du bouton « Créer un ticket ». |
| 2026-12-19 | `portail-web` | Besoin — `Service` : nom court (`short_title_fr/en`) pour le bandeau défilant et le pied de page, aujourd’hui dans `lang/*/portail.php` et associé au `slug` ; un changement de titre dans l’administration ne le modifie pas. |
| 2026-12-19 | `portail-web` | Besoin — `Notice` : date de publication. Sans `starts_at`, l’accueil affiche `created_at`, qui peut être celle du brouillon. Traductions anglaises des 12 services et des avis à saisir (`*_en` vides). |
| 2026-12-19 | `portail-web` | Besoin — `Setting::get()` interroge le cache à chaque appel (une requête SQL avec `CACHE_STORE=database`) : le mémoriser pendant la requête. |
| 2026-12-19 | `portail-api` | Conditions d’utilisation : `users.terms_accepted_at` (date) et `users.terms_version` (50 caractères), nullables, par une migration additive. À l’inscription, champ **`terms_accepted` obligatoire** sur le web et dans l’API (`RegisterShipper::rules()`). Version lue dans `settings.terms_version`, `null` = `[à fournir]` : la date est alors enregistrée sans version. Les comptes existants gardent deux valeurs nulles. L’adresse du texte reste `settings.links.terms`. |
| 2026-12-19 | `portail-api` | Accès d’un agent OIC réinitialisés par un super administrateur : `App\Actions\Staff\SendStaffPasswordReset` (lien pour choisir un nouveau mot de passe ; l’ancien reste valable jusque-là) et `App\Actions\Staff\ResetStaffTwoFactor` (clé, codes de secours et confirmation effacés). `handle(User $agent, User $by, string $reason)`. Policy `UserPolicy` : `sendPasswordReset`, `resetTwoFactor`. Exige un super administrateur dont la double authentification est confirmée ; interdit sur soi-même et sur un chargeur. Motif obligatoire, sessions et « se souvenir de moi » fermés, e-mail à l’agent (sans le motif). |
| 2026-12-19 | `portail-api` | Dernier recours, sur le serveur : `php artisan portail:reset-staff-access {email} [--password] [--two-factor] [--reason=]`, avec confirmation ; mêmes actions, journal sur le canal `system`, sans utilisateur. |
| 2026-12-19 | `portail-api` | `activity_logs.action` ajoutées : `staff.password_reset_sent` et `staff.two_factor_reset` (`changes.reason` = motif, seul texte libre admis dans le journal), `auth.two_factor_enabled`, `auth.recovery_codes_regenerated`, `auth.recovery_code_used` (tous les comptes). Jamais de code, de clé, de jeton ni de lien. |
| 2026-12-19 | `portail-api` | Besoins de `portail-admin` traités : `/docs/api` et `/docs/api.json` exigent la double authentification confirmée (sauf `APP_ENV=local`) ; un agent désactivé est renvoyé vers `/admin/connexion` (flash `error`) ; après un nouveau mot de passe, un agent arrive sur `/admin/connexion` (flash `success`), puis passe par la double authentification. La page `password.reset`, commune aux chargeurs et aux agents, reste à créer par `portail-web`. |
| 2026-12-19 | `portail-api` | Mots de passe : 10 caractères au moins, avec lettres et chiffres, règle confirmée pour tous les comptes. `StaffSeeder` refuse désormais un mot de passe non conforme dans tous les environnements, et plus seulement en production. |
| 2026-12-19 | `portail-admin` | Page `/admin/agents` livrée, limitée à la consultation des comptes et à la réinitialisation des accès (`SendStaffPasswordReset`, `ResetStaffTwoFactor`), sous `can:admin.staff` et `password.confirm`. Aucune table, colonne, action ni policy ajoutée. La fiche lit dans `activity_logs` les cinq actions liées aux accès et n’affiche que `changes.reason`. |
| 2026-12-19 | `portail-admin` | Besoin — agents, pour le module complet : actions et policies de création d’un compte, d’attribution des rôles, d’activation et de désactivation (avec protection du dernier super administrateur actif), et leurs actions de journal. |
| 2026-12-19 | `portail-admin` | Besoin — agents : préciser si un lien de nouveau mot de passe peut être envoyé à un agent désactivé. `UserPolicy::sendPasswordReset` l’autorise aujourd’hui, alors que ce compte ne peut pas se connecter. |
| 2026-12-19 | `portail-api` | Inscriptions fermées en production (`APP_ENV=production`) tant que `settings.links.terms` **et** `settings.terms_version` ne sont pas tous deux renseignés (`null`, vide ou `[à fournir]` = non renseigné, `Setting::isProvided()`). Règle unique : `RegisterShipper::isOpen()`, lisible par les écrans ; contrôle `RegisterShipper::ensureOpen()`, avant la validation des champs (aucun indice sur un e-mail existant) et de nouveau dans `handle()`. Exception `RegistrationClosed` : `403` `auth.registration_closed` dans l’API ; sur le web, retour à `register` avec le flash `error` (`domain.registration_closed`) et la saisie, sans les mots de passe. `GET /config` : booléen `registration_open`. Connexion, mot de passe oublié et comptes existants inchangés. Aucune table ni colonne. |
| 2026-12-19 | `portail-web` | Connexion, inscription, mot de passe oublié, nouveau mot de passe et vérification de l’e-mail livrés, branchés sur Fortify. Aucune table, colonne, action ni policy ajoutée. Page **`password.reset`** créée (`/reinitialiser-mot-de-passe/{token}?email=`), commune aux chargeurs et aux agents, avec `Referrer-Policy: same-origin` et `Cache-Control: no-store`, limitée à 10 ouvertures par minute ; lien expiré, utilisé, remplacé ou compte inconnu : même écran. `verification.notice` renvoie vers l’espace un compte déjà vérifié. |
| 2026-12-19 | `portail-web` | Pages d’erreur partagées `resources/views/errors/429.blade.php` (portail : délai d’attente) et `403.blade.php` (lien de vérification d’e-mail périmé). Sous `/admin`, et pour toute autre erreur 403, la page d’origine de Laravel est gardée : `portail-admin` peut y ajouter la sienne. |
| 2026-12-19 | `portail-web` | Décision de l’utilisateur : « Créer un ticket » devient « Nous contacter » dans le pied de page et dans la liste « En tant qu’invité, vous pouvez », vers la section Aide de l’accueil, tant que l’action de ticket invité n’existe pas. |
| 2026-12-19 | `portail-web` | Besoin — correction de l’adresse e-mail avant sa vérification : un chargeur qui s’est trompé d’adresse à l’inscription ne peut ni la changer ni se réinscrire avec le même NCC. L’écran le renvoie vers l’OIC en attendant. |
| 2026-12-19 | `portail-api` | Besoin de `portail-web` traité — correction de l’e-mail **avant** sa vérification : `App\Actions\Account\CorrectUnverifiedEmail`, `handle(User $user, string $email, bool $codeRequired = false): User`, règles des champs dans `rules()` (`email`, `current_password`). Refus : e-mail déjà vérifié (`409` `auth.email_already_verified`), agent OIC (`403` `auth.shipper_only`), compte désactivé (`403` `auth.account_disabled`), plus de 5 corrections par heure et par compte (`429` `auth.too_many_email_changes`) ; exception `EmailCorrectionRefused`. Codes et jetons de mot de passe de l’ancienne adresse supprimés, anciens liens refusés, nouveau message envoyé. `organizations.email` ne suit que s’il était identique à l’ancienne adresse. API : `PUT /auth/email`. Web : `PUT /verification-email/adresse`, route `verification.email.update`, sac d’erreurs `correctEmail`, flash `success` ou `error`. |
| 2026-12-19 | `portail-api` | `activity_logs.action` ajoutées : `account.email_corrected` (utilisateur) et `organization.updated` (structure, si son e-mail a suivi), avec `changes.fields` = `["email"]`, jamais les adresses. `User::markEmailAsVerified()` n’a d’effet que si l’adresse n’a pas changé entre-temps. Aucune table ni colonne. |
| 2026-12-19 | `portail-web` | Fiche service livrée avec les vraies données (`Service` publié, étapes, pièces, questions et documents publiés). Aucune table, colonne, action ni policy ajoutée. En-tête et pied de page suivent les fiches publiées : un service dépublié ou supprimé disparaît partout, un service ajouté apparaît. `DemoData::services()` retiré. Une rubrique vide ou entièrement entre crochets est masquée et citée une seule fois sous « Informations à venir ». |
| 2026-12-19 | `portail-web` | Téléchargement public : route `services.document` (`/services/{service:slug}/documents/{document:uuid}`), limitée aux documents publiés d’une fiche publiée, fichier présent sur le disque `public`, toujours en pièce jointe. Elle ne dépend pas de `php artisan storage:link`, contrairement à `Document::url()` (API) et à `services.cover_path` : ce lien est à créer sur chaque serveur. |
| 2026-12-19 | `portail-web` | Formulaire de correction de l’e-mail branché sur `verification.notice`. Pages d’erreur 403, 404 et 419 du portail, sans lecture en base ; sous `/admin`, pages d’origine de Laravel ; API inchangée. Une page 403 affiche le message d’une `PortailException` : ces messages doivent rester lisibles par un visiteur, sans détail technique. |
| 2026-12-19 | `portail-web` | Besoin — `Service` : contenus de la maquette sans colonne, gardés dans `lang/*/portail.php` (`service.custom.<slug>`) et donc non modifiables dans l’administration : points forts (BSC : 3 puces), faits du bandeau (« Arrimé au GUCE depuis le 18 septembre 2020 », « Disponible 24 h/24, 7 j/7 »), titre et texte de l’encadré. Chapô propre à la fiche, distinct de `summary_*`. Traductions de `fee_note` et `delay_note` (une seule colonne, en français). |
| 2026-12-19 | `portail-web` | Besoin — séminaires et Observatoire : leurs fiches annoncent un accès libre (`requires_account` faux), mais aucun écran public ne montre le calendrier ni les publications. L’encadré mène à l’espace chargeur en attendant. |
| 2026-12-19 | `portail-web` | Page Aide livrée (`help`, `/aide`) : `settings.contact`, questions publiées (générales, puis par fiche publiée, dans l’ordre du catalogue), fiches publiées, accès au compte selon `RegisterShipper::isOpen()`. Une question d’un service dépublié ou supprimé n’est pas affichée. Tous les liens « Nous contacter » et « Aide » y mènent, pages d’erreur comprises. Aucune table, colonne, action ni policy ajoutée. |
| 2026-12-19 | `portail-web` | Accueil, « Créer votre compte », étape 3 : décision de l’utilisateur, le texte suit la règle réelle (espace ouvert dès que l’e-mail est vérifié, structure vérifiée ensuite par l’OIC) et s’écarte donc de la maquette. |
| 2026-12-19 | `portail-web` | Besoin — `settings.contact` : horaires d’ouverture, en français et en anglais (clés à définir), modifiables dans l’administration. `/aide` affiche `[à fournir]` en attendant. |
| 2026-12-19 | `portail-web` | Tableau de bord livré (`app.dashboard`) avec les vraies données de `currentOrganization()` ; menu latéral et barre supérieure aussi, sur tous les écrans de l’espace. Aucune table, colonne, action ni policy ajoutée. Lecture seule dans `App\Http\Controllers\Portail\Support` : `ShipperCounters`, `ShipperFiles`, `ShipperDashboard`. Les autres écrans gardent `DemoData`. |
| 2026-12-19 | `portail-web` | Définitions retenues, à confirmer et à reprendre à l’identique dans `GET /dashboard` et `GET /search` : BSC en traitement = `submitted`, `in_review`, `incomplete`, `awaiting_payment` ; convoi en route = `en_route`, `stopped` ; demande de terrain en cours = `submitted`, `in_review` ; « En direct » = position reçue depuis moins de `settings.long_stop_minutes`. |
| 2026-12-19 | `portail-web` | Besoin — DUT : colonne `issued_at`. « DUT émis ce mois-ci » lit aujourd’hui `status_histories` (`to` = `issued`), et `created_at` à défaut d’historique. |
| 2026-12-19 | `portail-web` | Besoin — compteurs, dossiers récents et recherche dans des classes du domaine, communes au web et à l’API, au lieu des classes du portail. |
| 2026-12-19 | `portail-web` | Besoin — référentiel des ports (UN/LOCODE → nom, en français et en anglais). Cinq noms, ceux de la maquette, sont dans `lang/*/portail.php` (`ports`) ; tout autre code est affiché tel quel. |
| 2026-12-19 | `portail-web` | Besoin — `convoys.progress` : `0` par défaut, donc impossible à distinguer d’une progression inconnue ; le rendre nullable. Motif d’une suspension : conservé dans `status_histories` seulement, donc non affiché au chargeur ; à décider. |
| 2026-12-19 | `portail-web` | Décision de l’utilisateur : une question publiée n’est affichée (page Aide et fiche service) que si la question **et** la réponse, dans la langue affichée (repli sur le français), sont complètes : ni vides, ni porteuses d’un passage entre crochets, `[à fournir]` compris. Elle reparaît seule quand le texte est saisi. Règle unique du portail : `Catalog::isAnswered()`. Les crochets sont donc réservés, dans une question ou une réponse, aux informations attendues de l’OIC. |
| 2026-12-19 | `portail-web` | Besoin — `portail-api` : appliquer la même règle aux `faqs` de `GET /services/{slug}`, qui renvoie encore les questions sans réponse ; de préférence par une règle du domaine (`Faq`), que `Catalog::isAnswered()` appellerait à son tour. |
| 2026-12-19 | `portail-web` | Décisions de l’utilisateur, écarts avec la maquette — Accueil : l’étape 2 ne cite que des champs demandés par `RegisterShipper::rules()` (plus de « pièce du représentant ») ; la section Aide invite à contacter l’OIC, sans promesse de suivi ; la règle d’ouverture de l’espace est la même phrase sur l’Accueil, l’inscription et la page Aide. |
| 2026-12-19 | `portail-api` | **Module BSC** — décision de l’utilisateur : à la validation, l’agent saisit un montant en XOF ou choisit « sans frais », explicitement. Colonnes ajoutées à `bsc_requests` : `assigned_to`, `fee_decision`, `fee_decided_at`, `fee_decided_by`, `complement_reason`, `guce_status`, `guce_sent_at` ; à `bsc_documents` : `mime_type`, `size`, `reviewed_by`, `reviewed_at`, `deleted_at` ; à `payments` : `created_by`, `checkout_url`, `paid_key` ; à `service_requirements` : `document_kind`. Les deux exigences connues de la fiche BSC (connaissement, facture commerciale) reçoivent leur type dans la migration. Les BSC antérieurs gardent `fee_decision` nul. |
| 2026-12-19 | `portail-api` | BSC — écart avec la maquette : les frais sont fixés **pendant l’instruction**, donc après l’envoi. L’étape 4 « Paiement » du formulaire est informative tant que le dossier est en brouillon ; le paiement s’ouvre au statut `awaiting_payment`. |
| 2026-12-19 | `portail-api` | BSC — contrôle des pièces : possible seulement en `in_review` ; un refus exige un commentaire. `ReviewStatus` admet `accepted ⇄ rejected`, pour corriger une erreur avant la décision. Validation refusée (`409` `bsc.documents_not_reviewed`) tant qu’une pièce reste à vérifier ou qu’une pièce exigée n’est pas acceptée. Une pièce acceptée ne peut plus être retirée par le chargeur ; une pièce refusée compte comme manquante. |
| 2026-12-19 | `portail-api` | BSC — agent instructeur : celui qui prend en charge (`TakeBscRequest`), modifiable par `AssignBscRequest`. Après un complément, il reste assigné et c’est lui qui est prévenu. Tout `bsc_officer` peut décider d’un dossier assigné à un autre : à confirmer. |
| 2026-12-19 | `portail-api` | Paiements communs : contrat `App\Models\Contracts\Payable` (BSC aujourd’hui ; cartes, terrain et séminaires ensuite), actions `StartPayment` et `RecordPaymentEvent`, interface `PaymentGateway`. Montant lu sur le dossier, jamais dans la requête. Un paiement en attente est repris, pas doublé. |
| 2026-12-19 | `portail-api` | Connecteurs factices (`FakePaymentGateway`, `FakeGuceClient`) refusés en production : `ConnectorUnavailable` (`503`, `payment.unavailable` ou `guce.unavailable`). Un envoi simulé au GUCE donne `guce_status = simulated`, sans `guce_reference`. Une panne du GUCE donne `failed`, sans toucher au statut du BSC ; reprise par `ResendBscToGuce`. Codes propres aux agents (`409`) : `bsc.guce_not_failed`, `bsc.not_assignable`. |
| 2026-12-19 | `portail-api` | `activity_logs.action` ajoutées : `bsc_request.created`, `.updated` (noms des champs), `.document_added`, `.document_removed`, `.assigned`, `.fee_decided` (`fee_decision`, `amount_xof`, avec l’agent), `.pdf_generated`, `.pdf_failed`, `.guce_simulated`, `.guce_sent`, `.guce_failed`, `.guce_resent`, `payment.created`, `payment.refused` (`cause`), en plus de `<type>.<statut>` écrit par chaque transition. |
| 2026-12-19 | `portail-api` | Besoins de `portail-web` traités : compteurs, dossiers récents et recherche dans `App\Support\Shipper` (`Counters`, `Files`, `Overview`), communs au web et à l’API, avec les définitions retenues ; les classes du portail n’ajoutent que les liens et les textes de l’écran. Question complète : `Faq::isAnswered()`, appelée par `Catalog::isAnswered()` et par `GET /services/{slug}`. |
| 2026-12-19 | `portail-api` | À faire par `portail-admin` (module Fiches services) : garder `service_requirements.document_kind` quand une exigence de la fiche BSC est modifiée, sinon la pièce n’est plus contrôlée à la soumission. |
| 2026-12-19 | `portail-api` | **Correction des frais avant paiement** — décision de l’utilisateur : action `CorrectBscFees`, permission `correctFees`, règles ci-dessus (BSC et paiements). Aucune colonne ajoutée. `PaymentStatus` reçoit `cancelled` (depuis `pending` seulement), distinct de `failed` pour que le chargeur ne lise pas « échoué » et que `finance` reconnaisse une annulation de l’OIC. Codes `409` propres aux agents : `bsc.fee_not_correctable`, `bsc.fee_outdated`. |
| 2026-12-19 | `portail-api` | `activity_logs` : `bsc_request.fee_corrected` (`previous_amount_xof`, `fee_decision`, `amount_xof`, `reason`, avec l’agent) ; `payment.cancelled` ; `payment.refused` précise `cause`, `announced`, `amount_xof` (montant annoncé), une seule ligne par résultat. `reason` est un texte libre : l’écran rappelle à l’agent de n’y mettre aucune donnée personnelle. |
| 2026-12-19 | `portail-api` | Règles BSC confirmées par l’utilisateur : tout agent BSC peut décider d’un dossier confié à un collègue ; validation bloquée tant que les pièces ne sont pas contrôlées ; tout membre prépare, seuls titulaire et gestionnaire envoient et paient ; 20 pièces au plus par dossier. |
| 2026-12-19 | `portail-web` | Besoin (non codé) — adresse de retour vers le dossier après la page du prestataire de paiement, pour le web et pour l’application mobile. À ajouter à `PaymentGateway::createCheckout()` avec le prestataire choisi. |
| 2026-12-19 | `portail-web` | Besoin (non codé) — recherche de BSC commune au web (`BscController::search`) et à l’API (`filter[q]`), dans une classe du domaine : les deux ne cherchent pas dans les mêmes champs. |
| 2026-12-19 | `portail-web` | Besoin (non codé) — rappel : référentiel des ports (UN/LOCODE → nom, français et anglais), nécessaire aussi à la recherche commune ; liste `[à fournir]` par l’OIC. |
| 2026-12-19 | `portail-api` | À prévoir avec le prestataire de paiement : fermer sa page quand un paiement est annulé, s’il le permet ; confirmer qu’il transmet notre référence (`payments.uuid`) dans ses résultats ; choisir la réponse du webhook à un résultat refusé (aujourd’hui `409` ou `422`, que certains prestataires renvoient en boucle, sans double signalement). |
| 2026-12-19 | `portail-api` | **Libellé du statut BSC `incomplete`** — décision de l’utilisateur, écart voulu avec la maquette : « À compléter » (« To be completed ») remplace « Pièce manquante », car un complément peut porter sur une information et pas seulement sur une pièce. La valeur `incomplete` et les autres modules ne changent pas. |
| 2026-12-19 | `portail-api` | **Échec de transmission au GUCE masqué au chargeur** — décision de l’utilisateur : `failed` lui est présenté comme `pending`, par `BscRequest::guceStatusForShipper()`. Aucune colonne ni valeur modifiée. `portail-web` l’utilise à la place de `guce_status` ; `portail-admin` garde `guce_status`. |
| 2026-12-19 | `portail-api` | **Refaire une demande refusée** — décision de l’utilisateur : action `DuplicateBscRequest`, permission `duplicate`, possibilité `can_duplicate`, `POST /bsc/{uuid}/duplicate`, code `409` `bsc.not_rejected`. Aucune colonne ajoutée : l’origine est inscrite au journal, `bsc_request.created` avec `copied_from` (référence du dossier refusé). |
| 2026-12-19 | `portail-api` | **E-mail « BSC validé »** — décision de l’utilisateur : il ajoute « Aucun frais n’est à payer pour ce dossier. » (« No fee is due for this file. ») quand `fee_decision = waived`, dès la validation ou après une correction. Jamais après un paiement, ni quand `fee_decision` est nul (anciens dossiers). E-mail seulement : la notification en base et le push ne changent pas. |
| 2026-12-19 | `portail-api` | **Module Profil et structure** — colonnes ajoutées à `organization_documents` : `mime_type`, `size`, `reviewed_at`, `deleted_at` ; table `organization_invitations` (migration additive). Règles au §1. Transition ajoutée : `verified → pending`, quand un titulaire change une information contrôlée. |
| 2026-12-19 | `portail-api` | Actions `App\Actions\Organization` : `UpdateOrganizationContact`, `ChangeOrganizationIdentity`, `AddOrganizationDocument` (ajout et remplacement), `RemoveOrganizationDocument`, `ReviewOrganizationDocument`, `InviteMember`, `ResendInvitation`, `CancelInvitation`, `AcceptInvitation`, `RegisterInvitedMember`, `ChangeMemberRole`, `RemoveMember`, `LeaveOrganization`. Policies : `OrganizationPolicy` (`updateContact`, `changeIdentity`, `viewDocuments`, `manageDocuments`, `manageMembers`, `leave`), `OrganizationDocumentPolicy` (`view`, `delete`, `review`). Boutons : `App\Support\Organization\OrganizationAbilities`. |
| 2026-12-19 | `portail-api` | `activity_logs.action` ajoutées, sur la structure : `organization.updated` (noms des champs), `.document_added` et `.document_removed` (`kind`, `replaced`), `.member_invited`, `.invitation_resent`, `.invitation_cancelled` (`role`), `.member_joined`, `.member_removed`, `.member_left` (`member`, `role`), `.member_role_changed` (`member`, `from`, `to`). `member` est l'`uuid` du compte ; jamais de nom ni d'adresse. |
| 2026-12-19 | `portail-api` | Besoin de `portail-admin` traité : contrôle d'une pièce de structure (`ReviewOrganizationDocument`, permission `review` sur la pièce). À faire par `portail-admin` : passer l'empreinte à `VerifyOrganization`, sans quoi la protection contre une page périmée ne joue pas. |
| 2026-12-19 | `portail-api` | À créer par `portail-web` : page `/invitation/{token}`, hors du groupe `/espace` (une personne sans structure doit y accéder) ; l'e-mail d'invitation y mène déjà. |
| 2026-12-19 | `portail-api` | Non prévu au contrat, donc **non codé**, à décider : choix de la structure active d'une personne membre de plusieurs structures (la première rejointe est toujours utilisée : une seconde structure n'est pas consultable), préférences de notification, changement d'e-mail d'un compte vérifié. |
| 2026-12-19 | `portail-web` | Pages `/espace/profil`, `/espace/structure` et `/invitation/{token}` livrées sur les actions et policies existantes ; aucune règle ajoutée. Un compte sans structure garde la réponse 403 de `EnsureShipper`, avec une page qui explique comment rejoindre une structure. Entrée de menu « Ma structure » ajoutée, absente de la maquette. |
| 2026-12-19 | `portail-web` | Besoin (non codé) — `portail-api` : choix de la structure active. En attendant, la personne qui accepte une seconde invitation lit que son espace continue d’afficher la première. |
| 2026-12-19 | `portail-web` | Besoin (non codé) — `portail-api` : limite de débit sur `user-password.update` (essais du mot de passe actuel) ; jeton d’invitation ou de réinitialisation conservé en clair dans la table `sessions` (`_previous.url`, `url.intended`) ; `lang/en/domain.php` et `notifications.php` disent « company » là où le portail dit « organisation ». |
