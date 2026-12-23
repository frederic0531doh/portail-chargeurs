# API du Portail des Chargeurs — version 1 (application mobile)

API REST JSON consommée par l'**application mobile** (iOS et Android) des chargeurs, et utilisable plus tard par des partenaires. Elle expose les mêmes services que l'espace web, par les **mêmes actions métier** (`app/Actions`).

## Principes

| Sujet | Règle |
| --- | --- |
| Base | `https://<domaine>/api/v1` — tout changement incompatible ouvre `/api/v2` ; `v1` reste servie au moins 12 mois. |
| Authentification | **Laravel Sanctum, jetons personnels par appareil** (`Authorization: Bearer <token>`). Un jeton par appareil, nommé `device_name`, avec capacités (`abilities`). Expiration 90 jours glissants (à confirmer) ; révocation à la déconnexion et depuis l'admin. |
| Format | `Content-Type: application/json`, réponses via `JsonResource` : `{ "data": … }`, listes `{ "data": [], "links": {}, "meta": {} }`. |
| Identifiants | `uuid` et `reference` uniquement ; jamais l'`id` interne. |
| Langue | En-tête `Accept-Language: fr` (défaut) ou `en` ; libellés de statut traduits dans `status_label`. |
| Dates | ISO 8601 avec fuseau (`2026-12-19T10:14:00+00:00`). Montants XOF en entiers (`amount_xof`). |
| Pagination | `?page[size]=20&page[cursor]=…` (pagination par curseur pour les listes longues : convois, positions, notifications) ; `?page=` simple pour le reste. Maximum 100. |
| Filtres et tri | `?filter[status]=submitted&filter[q]=…&sort=-created_at`. |
| Erreurs | Codes HTTP standard. Corps : `{ "message": "…", "code": "bsc.invalid_transition", "errors": { "champ": ["…"] } }`. `401` jeton invalide, `403` policy, `404`, `409` transition impossible, `422` validation, `426` version d'application trop ancienne, `429` limite atteinte, `503` maintenance (`retry_after`). |
| Idempotence | En-tête `Idempotency-Key` (UUID généré par l'application) **obligatoire** sur les soumissions, émissions, paiements et inscriptions : une même clé rejouée renvoie la même réponse (table `idempotency_keys`, 24 h). |
| Limites | `throttle:api` 120 requêtes/min par jeton ; `auth` 5/min par IP ; mot de passe actuel 5 erreurs par compte en 15 min ; ingestion GPS limitée par client. |
| Version minimale | En-têtes `X-App-Version` et `X-App-Platform` envoyés par l'application ; si la version est inférieure à `settings.mobile_min_version`, réponse `426` avec l'URL de mise à jour. |
| Fichiers | Envoi en `multipart/form-data` (PDF, JPG, PNG ; 10 Mo max ; analyse antivirus si disponible). Téléchargement par **URL signée temporaire** (15 min) renvoyée dans `download_url`. |
| Documentation | OpenAPI 3.1 générée depuis le code (proposer `dedoc/scramble`, sur accord) et publiée sur `/docs/api` (accès restreint) ; squelette de départ : `docs/portail/openapi.yaml`. |
| Temps réel | Positions des convois par interrogation (`GET …/positions?since=`) toutes les 30 s ; Laravel Reverb (WebSocket) en option, sur accord. Notifications push via Firebase Cloud Messaging. |
| Hors connexion | L'application garde les brouillons localement ; le serveur accepte `client_uuid` à la création pour éviter les doublons lors de la resynchronisation. |

## Points d'accès

### Authentification et compte

| Méthode | Chemin | Description |
| --- | --- | --- |
| POST | `/auth/register` | Création du compte et de la structure (profil, raison sociale, NCC, RCCM, représentant, téléphone, e-mail, mot de passe, acceptation des conditions d'utilisation). Statut `pending`. |
| POST | `/auth/login` | `email` ou n° de compte + `password` + `device_name` → `{ token, user, organization }` |
| POST | `/auth/logout` | Révoque le jeton courant |
| POST | `/auth/forgot-password` · `/auth/reset-password` | Réinitialisation par code envoyé par e-mail (ou SMS, à confirmer) |
| POST | `/auth/email/verify` · `/auth/email/resend` | Vérification de l'e-mail par code à 6 chiffres |
| PUT | `/auth/email` | Corriger son adresse e-mail tant qu'elle n'est pas vérifiée (`email`, `current_password`) |
| GET | `/me` | Utilisateur, structure active, rôle dans la structure, droits (`can.submit_bsc`…) |
| PATCH | `/me` | Nom, téléphone, langue |
| PUT | `/me/password` | Changement de mot de passe |
| GET | `/me/organizations` | Structures dont la personne est membre |
| PUT | `/me/organization` | Changer de structure active |
| GET/PATCH | `/organization` | Structure active et boutons ; `PATCH` : coordonnées seulement |
| PUT | `/organization/identity` | Changer une information contrôlée d'une structure vérifiée (retour en vérification) |
| POST | `/organization/resubmit` | Corriger et renvoyer une structure refusée |
| GET/POST | `/organization/documents` | Pièces de vérification (NCC, RCCM, pièce du représentant) |
| POST/DELETE | `/organization/documents/{uuid}` | Remplacer (nouveau fichier) / retirer une pièce |
| GET | `/organization/members` | Membres de la structure (rôle `owner`) |
| PATCH/DELETE | `/organization/members/{uuid}` | Changer le rôle / retirer un membre (rôle `owner`) |
| POST | `/organization/leave` | Quitter la structure |
| GET/POST | `/organization/invitations` | Invitations en cours / inviter par e-mail (rôle `owner`) |
| POST/DELETE | `/organization/invitations/{uuid}/resend` · `/organization/invitations/{uuid}` | Renvoyer / annuler une invitation |
| POST | `/auth/invitations/preview` · `/auth/invitations/register` · `/auth/invitations/accept` | Lire une invitation / créer son compte / accepter avec son compte |
| POST/DELETE | `/devices` | Enregistrer / retirer le jeton push FCM de l'appareil |

### Espace invité (sans jeton)

| Méthode | Chemin | Description |
| --- | --- | --- |
| GET | `/services` | Les 12 services (filtre `category`) |
| GET | `/services/{slug}` | Fiche : description, public, étapes, pièces, FAQ, documents |
| GET | `/notices` | Avis et informations en cours |
| GET | `/parkings` | Parcs de stationnement et places disponibles |
| GET | `/seminars` | Calendrier des séminaires publiés |
| GET | `/observatory/publications` · `/observatory/indicators` | Publications et indicateurs publics |
| POST | `/tickets` | Ticket d'assistance (invité : nom, e-mail obligatoires) |
| GET | `/verify/dut/{token}` · `/verify/card/{token}` | Vérification d'un DUT ou d'une carte du chargeur (QR code) |
| GET | `/config` | Version minimale de l'application, liens utiles, version des conditions d'utilisation, inscriptions ouvertes ou fermées, mode maintenance |

### Espace chargeur (jeton requis)

| Module | Points d'accès |
| --- | --- |
| Tableau de bord | `GET /dashboard` → compteurs (BSC en traitement, DUT du mois, convois en route, demandes de terrain), 5 dossiers récents, convois actifs, carte du chargeur |
| BSC | `GET /bsc` · `POST /bsc` (brouillon) · `GET /bsc/{uuid}` · `PATCH /bsc/{uuid}` (brouillon ou complément) · `POST /bsc/{uuid}/submit` · `POST /bsc/{uuid}/cancel` · `POST /bsc/{uuid}/duplicate` · `POST /bsc/{uuid}/documents` · `DELETE /bsc/{uuid}/documents/{doc}` · `GET /bsc/{uuid}/history` · `GET /bsc/{uuid}/pdf` (détail : « Précisions du module BSC ») |
| DUT | `GET /dut` · `POST /dut` · `GET/PATCH /dut/{uuid}` · `POST /dut/{uuid}/issue` · `POST /dut/{uuid}/depart` · `POST /dut/{uuid}/deliver` · `POST /dut/{uuid}/cancel` · `GET /dut/{uuid}/history` · `GET /dut/{uuid}/pdf` (détail : « Précisions du module DUT ») |
| Bourse de Fret | `GET /freight/offers` (place de marché, filtres origine, destination, marchandise, date) · `GET /freight/offers/mine` · `POST /freight/offers` · `GET/PATCH /freight/offers/{uuid}` · `POST /freight/offers/{uuid}/publish` · `POST /freight/offers/{uuid}/cancel` · `GET /freight/offers/{uuid}/proposals` · `POST /freight/offers/{uuid}/proposals` (transporteur) · `POST /freight/proposals/{uuid}/accept` · `POST /freight/proposals/{uuid}/withdraw` · `GET/POST /freight/capacities` |
| Convois | `GET /convoys` (filtre statut) · `POST /convoys` · `GET /convoys/{uuid}` (véhicules, points de passage, événements) · `GET /convoys/{uuid}/positions?since=` · `POST /convoys/{uuid}/share` (lien de suivi temporaire) · `GET/POST /vehicles` |
| Services de terrain | `GET /field-requests?filter[type]=escort` · `POST /field-requests` (`type` + `details`) · `GET/PATCH /field-requests/{uuid}` · `POST /field-requests/{uuid}/submit` · `POST /field-requests/{uuid}/cancel` |
| Carte du chargeur | `GET /shipper-card` · `POST /shipper-card` (demande) · `POST /shipper-card/renew` · `GET /shipper-card/pdf` (détail : « Précisions du module Carte du chargeur ») |
| SYSANEV | `GET /sysanev/link` (URL d'accès authentifiée) · `GET /sysanev/simulations` (si SYSANEV expose une API) |
| Séminaires | `POST /seminars/{uuid}/registrations` · `GET /seminars/registrations` · `DELETE /seminars/registrations/{uuid}` |
| Paiements | `POST /payments` (`payable_type`, `payable_uuid`) → `{ payment, checkout_url }` · `GET /payments/{uuid}` · `GET /payments/{uuid}/receipt` |
| Notifications | `GET /notifications` · `POST /notifications/{id}/read` · `POST /notifications/read-all` |
| Assistance | `GET /tickets` · `POST /tickets` · `GET /tickets/{uuid}` · `POST /tickets/{uuid}/messages` |
| Recherche | `GET /search?q=` (n° de BSC, de DUT, de convoi, de demande) |

### Machines (hors application mobile)

| Méthode | Chemin | Description |
| --- | --- | --- |
| POST | `/telemetry/positions` | Ingestion par lot des positions GPS (`tracker_id`, `lat`, `lng`, `speed_kmh`, `recorded_at`), authentifiée par un jeton `api_clients` de type `telemetry`. Traitement en file d'attente (geofencing, points de passage, arrêts). |
| POST | `/webhooks/payments/{provider}` | Retour du prestataire de paiement (signature vérifiée, idempotent) |

## Exemple de ressource

```json
{
  "data": {
    "uuid": "9b1d…",
    "reference": "BSC-2026-04812",
    "status": "incomplete",
    "status_label": "À compléter",
    "route": { "port_of_loading": "BEANR", "port_of_discharge": "CIABJ" },
    "goods": { "description": "Conteneurs 2 × 40’", "hs_code": "8708.99", "packaging": "container_40", "containers_count": 2 },
    "amount_xof": null,
    "missing_documents": ["commercial_invoice"],
    "actions": { "can_edit": true, "can_submit": true, "can_cancel": true },
    "created_at": "2026-12-16T09:12:00+00:00",
    "updated_at": "2026-12-17T14:03:00+00:00"
  }
}
```
Le bloc `actions` indique à l'application quels boutons afficher : il est calculé par les policies, l'application ne recode pas les règles.

## Notifications push (FCM)

| Événement | Destinataires | Données (`data`) |
| --- | --- | --- |
| BSC : complément demandé, paiement attendu, montant corrigé, validé, refusé | Membres de la structure | `type=bsc`, `uuid` |
| DUT émis | Créateur | `type=dut`, `uuid` |
| DUT annulé par l'OIC | Membres de la structure | `type=dut`, `uuid` |
| Nouvelle proposition / proposition acceptée | Chargeur / transporteur | `type=freight`, `uuid` |
| Convoi : départ, point de passage, arrêt prolongé, sortie de corridor, arrivée | Structure du convoi | `type=convoy`, `uuid` |
| Demande de terrain confirmée ou refusée | Créateur | `type=field_request`, `uuid` |
| Carte du chargeur à renouveler (J-60, J-30, J-7) | `owner` | `type=shipper_card` |
| Avis publié avec envoi push (un seul envoi par avis) | Tous les chargeurs, un profil ou une structure | `type=notice`, `uuid`, `kind` |

Envoi via une file d'attente ; un jeton refusé par FCM est supprimé de `devices`. Paquet proposé (sur accord) : `laravel-notification-channels/fcm` ou `kreait/laravel-firebase`.

## Sécurité

- Policies sur chaque ressource : un chargeur ne voit que les données de **sa** structure ; tests obligatoires d'accès croisé (structure A → ressource de B = 404).
- Validation par `FormRequest` ; mêmes règles que le web (classes partagées dans `app/Http/Requests/Shared` ou règles exposées par les actions).
- Journal `activity_logs` avec `channel = api`.
- Jamais de données personnelles dans les URL ni dans les journaux.
- CORS limité aux domaines connus (l'application mobile native n'en a pas besoin).

## Précisions de la v1 (socle, 2026-12-19)

Points d'accès ouverts : `/auth/*`, `/me`, `/me/password`, `/devices`, `/config`, `/services`, `/services/{slug}`. Les autres arrivent avec leur module.

- **Inscription et connexion** : réponse `{ token, expires_at, user, organization }`, sans enveloppe `data`. `device_name` est obligatoire dans les deux cas. Une connexion avec le même `device_name` remplace le jeton précédent.
- **Conditions d'utilisation** : `POST /auth/register` exige `terms_accepted` à `true` ; sinon `422` `validation.failed`, erreur sur `terms_accepted`. Le serveur enregistre la date et la version en vigueur. `GET /config` donne la version (`terms_version`) et l'adresse du texte (`links.terms`), toutes deux `null` tant que l'OIC ne les a pas fournies. Champ ajouté à la v1 avant la publication de tout client (2026-12-19).
- **Inscriptions fermées** : en production, tant que l'OIC n'a pas fourni l'adresse **et** la version des conditions d'utilisation, `POST /auth/register` répond `403` `auth.registration_closed`, avant toute validation des champs. `GET /config` donne `registration_open` (booléen) : à `false`, l'application masque l'inscription ; la connexion reste ouverte. Ajout compatible (2026-12-19).
- **Mot de passe** : 10 caractères au moins, avec lettres et chiffres.
- **Identifiant de connexion** : champ `login`, e-mail seulement tant que l'OIC n'a pas défini le numéro de compte chargeur.
- **Codes à 6 chiffres** : valables 15 minutes, 5 essais, 5 envois par heure. `/auth/reset-password` attend `email`, `code`, `password`, `password_confirmation`. `/auth/email/verify` attend `code`.
- **`GET /me`** : `organization`, `role` et `can` (`create_drafts`, `submit_bsc`, `issue_dut`, `publish_freight`, `submit_field_request`, `pay`, `view_freight_contacts`, `manage_members`).
- **E-mail non vérifié** : `/me` et `/auth/*` restent accessibles ; tout le reste de l'espace chargeur répond `403` `auth.unverified`.
- **`PUT /auth/email`** : corps `{ email, current_password }`, réponse `200` identique à `GET /me`. Un nouveau code part vers la nouvelle adresse ; les codes, liens et réinitialisations de mot de passe de l'ancienne ne fonctionnent plus. Le jeton de l'appareil reste valable. Refus : `409` `auth.email_already_verified`, `422` `validation.failed` (adresse invalide, déjà prise ou inchangée, mot de passe faux), `429` `auth.too_many_email_changes` (5 corrections par heure et par compte, avec `retry_after`) ou `auth.too_many_codes` (l'adresse n'est alors pas modifiée). Ajout compatible (2026-12-19).
- **`DELETE /devices`** : corps `{ push_token }`. La déconnexion retire aussi l'appareil.
- **Idempotence** : seules les réponses réussies sont conservées ; après une erreur, la même clé peut resservir. Une réponse rejouée porte l'en-tête `Idempotency-Replayed: true`.
- **Limite `auth`** : 5 requêtes par minute, par adresse IP et par point d'accès ; à la connexion, 10 par minute et par compte.
- **`/config`** reste accessible en maintenance et avec une application trop ancienne. Une valeur `null` n'a pas encore été fournie par l'OIC.

| `code` | Statut |
| --- | --- |
| `bad_request`, `idempotency.key_required` | 400 |
| `auth.unauthenticated`, `payment.invalid_signature` | 401 |
| `auth.forbidden`, `auth.unverified`, `auth.shipper_only`, `auth.organization_required`, `auth.two_factor_required`, `auth.registration_closed`, `invitation.wrong_account` | 403 |
| `not_found`, `invitation.invalid` | 404 |
| `method_not_allowed` | 405 |
| `{module}.invalid_transition`, `idempotency.in_progress`, `auth.email_already_verified`, `bsc.not_editable`, `bsc.not_in_review`, `bsc.document_locked`, `bsc.too_many_documents`, `bsc.documents_not_reviewed`, `bsc.not_validated`, `bsc.not_rejected`, `bsc.pdf_pending` (avec `retry_after`), `dut.not_editable`, `dut.not_issued`, `dut.pdf_pending` (avec `retry_after`), `payment.not_due`, `payment.already_paid`, `payment.amount_changed`, `payment.not_paid`, `payment.receipt_pending` (avec `retry_after`), `organization.identity_locked`, `organization.document_locked`, `organization.too_many_documents`, `organization.last_owner`, `organization.own_membership`, `organization.already_member`, `organization.invitation_exists`, `organization.invitation_closed`, `organization.not_active` (avec `active_organization`), `invitation.account_exists` | 409 |
| `validation.failed` (avec `errors`), `idempotency.key_reused`, `payment.amount_mismatch` | 422 |
| `app.update_required` (avec `min_version`, `update_url`) | 426 |
| `rate_limited`, `auth.too_many_codes`, `auth.too_many_email_changes`, `auth.too_many_password_attempts` (avec `retry_after`), `organization.too_many_invitations` | 429 |
| `server_error` | 500 |
| `maintenance` (avec `retry_after`), `payment.unavailable` (aucun prestataire) | 503 |

## Précisions du module BSC (2026-12-19)

Points d'accès ouverts : `/bsc…`, `/payments…`, `/dashboard`, `/search` et `/webhooks/payments/{provider}`. Ajouts compatibles.

- **Saisie** : `POST /bsc` et `PATCH /bsc/{uuid}` reçoivent les noms de colonnes à plat, tous facultatifs (`vessel_name`, `voyage_number`, `bill_of_lading`, `port_of_loading`, `port_of_discharge`, `eta`, `shipper_name`, `consignee_name`, `goods_description`, `hs_code`, `packaging`, `containers_count`, `container_numbers[]`, `gross_weight_kg`, `fob_value`, `currency`). Seuls les champs présents changent ; `null` efface. Un champ rempli doit être au bon format. Tout autre champ (`amount_xof`, `status`…) est ignoré.
- **Réponse** : blocs `route` et `goods`, `amount_xof` et `fee_decision` (`null` = pas encore décidé, `waived` = sans frais, `charged` = montant à payer), `missing_fields`, `missing_documents`, `documents`, `payment`, `guce`, `complement_reason`, `rejection_reason`, `actions`. La liste ne contient ni `documents`, ni `payment`, ni `missing_fields`.
- **`actions`** : `can_edit`, `can_submit`, `can_cancel`, `can_pay`, `can_download_pdf`, `can_duplicate`. `can_submit` suit les droits et le statut ; les informations encore absentes sont dans `missing_fields` et `missing_documents`.
- **Hors connexion** : `client_uuid` (UUID) à la création. Un second envoi avec le même `client_uuid` renvoie le dossier existant (`200` au lieu de `201`), sans le modifier.
- **Liste** : `filter[status]` (une ou plusieurs valeurs séparées par des virgules), `filter[q]` (référence, connaissement, navire, marchandise), `sort` = `created_at`, `updated_at`, `submitted_at` ou `reference`, avec `-` pour l'ordre décroissant (défaut `-created_at`). Pagination `?page=2`, ou `?page[number]=2&page[size]=50` (100 au plus).
- **Soumission** : en-tête `Idempotency-Key` obligatoire. Tout est contrôlé : `422` avec `errors` par champ, et `errors.documents` pour les pièces exigées absentes.
- **Pièces** : `multipart/form-data`, champs `kind` et `file` ; PDF, JPG ou PNG, 10 Mo au plus, 20 pièces au plus par dossier. Le type est lu dans le contenu du fichier. `download_url` : adresse signée, valable 15 minutes, à appeler **avec le jeton** ; la policy est vérifiée de nouveau.
- **`GET /bsc/{uuid}/pdf`** → `{ data: { download_url, expires_at } }`. `409` `bsc.not_validated` avant la validation, `409` `bsc.pdf_pending` tant que le document se prépare.
- **`GET /bsc/{uuid}/history`** : `from`, `to`, `to_label`, `comment`, `by` (`oic`, `shipper` ou `system`, jamais le nom d'un agent), `created_at`.
- **`guce`** : `null` avant la validation, puis `status`, `status_label` et `reference`. `status` vaut `pending`, `simulated` ou `sent`. La valeur `failed` reste dans la liste de la v1, mais n'est plus renvoyée : pendant un échec, l'application reçoit `pending` et l'OIC s'en occupe (2026-12-19).
- **Refaire une demande refusée** : `POST /bsc/{uuid}/duplicate`, corps `{ client_uuid }` (UUID **obligatoire**, nouveau pour chaque copie). Réponse : le nouveau brouillon (`201`), ou le dossier déjà créé avec ce `client_uuid` (`200`). Les informations saisies sont reprises, sans les pièces ; une arrivée prévue passée et les valeurs devenues invalides sont laissées vides (`missing_fields`). `409` `bsc.not_rejected` si le dossier n'est pas refusé, `422` sans `client_uuid` valable. Bouton : `actions.can_duplicate`. Ajout compatible (2026-12-19).
- **`POST /payments`** : `payable_type` (`bsc`), `payable_uuid`, en-tête `Idempotency-Key`. Réponse `{ payment, checkout_url }` (`201`, ou `200` si un paiement en attente est repris). Le montant vient du dossier ; un montant envoyé est ignoré. `409` `payment.not_due` ou `payment.already_paid`, `503` `payment.unavailable`.
- **`GET /payments/{uuid}/receipt`** → `{ data: { download_url, expires_at } }`, ou `409` `payment.not_paid` / `payment.receipt_pending`.
- **Montant corrigé par l'OIC** : tant qu'un BSC attend son paiement, `amount_xof` peut changer, ou le BSC être validé « sans frais ». Le paiement en attente passe au statut `cancelled` (nouvelle valeur de `payment.status`), son `checkout_url` devient `null`. L'application relit le dossier avant d'ouvrir une page de paiement, puis appelle `POST /payments` avec une **nouvelle** clé : une clé déjà utilisée renvoie l'ancienne réponse, ou `422` `idempotency.key_reused`. `409` `payment.amount_changed` si la correction arrive pendant l'ouverture de la page. Le motif n'est pas renvoyé. Un `payment.status` inconnu se traite comme un paiement clos. Ajout compatible, avant la publication de tout client (2026-12-19).
- **Webhook** : signature vérifiée par le connecteur du prestataire ; un envoi rejoué renvoie `200` sans nouvel effet. Accessible pendant la maintenance.
- **`GET /dashboard`** : `counters` (`bsc_pending`, `dut_issued_this_month`, `dut_in_transit`, `convoys_active`, `field_requests_pending`, `unread_notifications`), `recent_files` (5), `active_convoys` (3), `card`. Mêmes définitions que le tableau de bord web.
- **`GET /search?q=`** : 100 caractères au plus, 20 résultats au plus ; `meta.truncated` signale qu'il y en a d'autres.
- **`GET /services/{slug}`** : une question dont le texte ou la réponse est vide ou porte encore un passage entre crochets n'est plus renvoyée.

## Précisions du module Profil et structure (2026-12-19)

Ajouts compatibles. Toutes les adresses `/organization…` portent sur la structure active (`GET /me`) et demandent un e-mail vérifié.

- **`GET /organization`** : les champs de `organization` déjà connus, plus `role`, `role_label` et `actions` (`can_edit_contact`, `can_change_identity`, `can_resubmit`, `can_view_documents`, `can_add_document`, `can_manage_members`, `can_leave`). `GET /me` ne change pas.
- **`PATCH /organization`** : `address`, `city`, `phone`, `email`, tous facultatifs ; `null` efface `address` et `city`. Les autres champs sont ignorés.
- **`PUT /organization/identity`** : `legal_name`, `profile`, `ncc`, `rccm` et `reverification_accepted` à `true`, tous obligatoires. La structure repasse à `pending` : ni envoi ni paiement avant la nouvelle vérification. Les pièces `accepted` repassent à `pending` et peuvent être remplacées ; de même après un renvoi qui change l'un de ces champs. L'application prévient l'utilisateur avant l'envoi. Sans aucun changement, rien n'est modifié. `409` `organization.identity_locked` si la structure n'est pas vérifiée.
- **`POST /organization/resubmit`** : mêmes quatre champs, en-tête `Idempotency-Key` obligatoire. `409` `organization.invalid_transition` si la structure n'est pas refusée.
- **Pièces** : `multipart/form-data`, `kind` (`ncc`, `rccm`, `id_representative`, `other`) et `file` ; PDF, JPG ou PNG, 10 Mo au plus, type lu dans le contenu. Remplacer : `POST /organization/documents/{uuid}` avec `file` seulement ; le type est gardé et la nouvelle pièce a un nouvel `uuid`. Pièce acceptée : `409` `organization.document_locked`. `download_url` : adresse signée, 15 minutes, à appeler avec le jeton. Rôle `agent` : `403`. Pièces obligatoires : `[à fournir]` par l'OIC.
- **Inviter** : `POST /organization/invitations`, `{ email, role }`. La réponse ne dit jamais si l'adresse possède un compte, et ne contient jamais le lien. `409` `organization.already_member` ou `organization.invitation_exists`, `429` `organization.too_many_invitations`.
- **Répondre à une invitation** : le jeton du lien reçu par e-mail est envoyé dans le corps (`token`), jamais dans l'adresse. `preview` (sans jeton d'accès) → `{ data: { organization, email, role, role_label, expires_at, account_exists } }`. `account_exists` à `true` : se connecter, puis `accept` (réponse identique à `GET /me`). Sinon `register` : `token`, `name`, `phone`, `password`, `terms_accepted`, `device_name`, en-tête `Idempotency-Key` ; réponse identique à `POST /auth/register`. Lien inconnu, expiré, annulé ou déjà utilisé : même réponse, `404` `invitation.invalid`.
- **Membres** : identifiés par leur `uuid`. `PATCH` : `{ role }`, réponse `204`. `409` `organization.last_owner` si la structure n'avait plus de titulaire actif ; `409` `organization.own_membership` pour se retirer soi-même (`POST /organization/leave`).
- **Retrait ou départ** : si le compte n'a plus de structure, ses jetons sont révoqués (`401` à l'appel suivant) ; il peut se reconnecter, mais l'espace chargeur répond `403` `auth.organization_required`.
- **Push** : pièce refusée, `type=organization`, `uuid` de la structure, aux titulaires et gestionnaires.

## Structure active et plusieurs appareils (2026-12-19)

Ajouts compatibles : une application qui les ignore fonctionne comme avant.

- **Le choix vaut pour le compte**, donc pour le portail et l'application à la fois : le changer ici le change partout. Sans choix, ou après un retrait, la structure active est la première rejointe parmi celles qui restent.
- **`GET /me/organizations`** → `{ data: [ { uuid, legal_name, …, role, role_label, is_active } ] }`, dans l'ordre d'arrivée, sans pagination. Mêmes champs que `organization` dans `GET /me`.
- **`PUT /me/organization`** : corps `{ organization_uuid }`, réponse identique à `GET /me`, avec les nouveaux droits. `404` si la personne n'est pas membre, `422` sans UUID valable. Sans effet si la structure est déjà active. L'application vide ensuite ses listes.
- **`POST /auth/invitations/accept`** rend aussi la nouvelle structure active ; la réponse la contient déjà.
- **En-tête `X-Organization`** (`uuid`) : structure que l'application affiche. Facultatif dans la v1, mais **l'application doit l'envoyer à chaque appel**. Si cette structure n'est plus active (changée sur un autre appareil ou sur le portail, ou accès perdu), réponse `409` `organization.not_active`, avec `active_organization` (`uuid`, `legal_name`) ; rien n'est lu ni écrit. L'application relit alors `GET /me` et prévient l'utilisateur.
- **Adresses contrôlées**, parce que leur résultat dépend de la structure active : `/dashboard`, `/search`, `/organization…`, `GET /bsc`, `POST /bsc`, `GET /dut`, `POST /dut`, `GET /convoys`, `POST /convoys`, `GET /vehicles` et `POST /vehicles` (ajout du module Convois, 2026-12-20). Ailleurs, l'en-tête est ignoré : une adresse qui nomme un dossier (`/bsc/{uuid}…`, `/payments`) agit sur ce dossier, quelle que soit la structure active.
- **Brouillons hors connexion** : l'application garde l'`uuid` de la structure avec chaque brouillon et l'envoie dans `X-Organization` à la synchronisation. En cas de `409`, elle garde le brouillon et propose de changer de structure ; elle ne change jamais sans accord. Sans l'en-tête, le dossier est créé dans la structure active du moment : le champ `organization` (`uuid`, `legal_name`) de chaque BSC dit laquelle.
- **`client_uuid`** : un second envoi rend le dossier existant (`200`), même s'il a été créé dans une autre structure de la personne. Copier un brouillon dans une autre structure demande un nouveau `client_uuid`.
- **`Idempotency-Key`** : le contrôle de `X-Organization` passe avant. Après un `409` `organization.not_active`, la même clé peut resservir une fois la bonne structure active, et rend la première réponse si l'envoi avait réussi.
- **`PUT /me/password`** : après 5 mots de passe actuels faux en 15 minutes pour un compte, web (confirmation du mot de passe comprise) et application ensemble, `429` `auth.too_many_password_attempts` avec `retry_after`. Un mot de passe juste remet le compteur à zéro. La limite `auth` par adresse IP reste en place.

## Précisions du module DUT (2026-12-20)

Points d'accès ouverts : `/dut…` et `/verify/dut/{token}`. Ajouts compatibles.

- **Saisie** : `POST /dut` et `PATCH /dut/{uuid}` reçoivent à plat, tous facultatifs : `carrier_name`, `tractor_plate`, `trailer_plate`, `driver_name`, `driver_phone`, `driver_license`, `origin`, `destination`, `goods_description`, `weight_kg`, `departure_at`, `bsc_uuid`. Seuls les champs présents changent ; `null` efface. Tout autre champ est ignoré. `client_uuid`, `X-Organization`, liste, tri et pagination : comme pour le BSC.
- **`departure_at`** : `2026-12-22`, `2026-12-22T06:00` (heure d'Abidjan) ou ISO 8601 avec fuseau. C'est le départ prévu.
- **`bsc_uuid`** : BSC de la même structure, déjà envoyé et ni refusé ni annulé ; sinon `422` sur `bsc_uuid`.
- **Immatriculations** : lettres, chiffres, espaces et tirets, 20 caractères au plus ; mises en majuscules.
- **Réponse** : `status`, blocs `carrier`, `vehicle`, `driver`, `route`, `goods`, `bsc` et `convoy` (`null` ou `uuid` et `reference`), `departure_at`, `issued_at`, `arrived_at`, `cancellation_reason`, `actions` (`can_edit`, `can_issue`, `can_cancel`, `can_depart`, `can_deliver`, `can_download_pdf`). Le détail ajoute `missing_fields` et `verification_url` (contenu du QR code ; `null` avant l'émission).
- **Liste** : `filter[status]`, `filter[q]` (référence, immatriculation avec ou sans espaces, transporteur, trajet, marchandise), `sort` = `created_at`, `updated_at`, `issued_at`, `departure_at` ou `reference`.
- **`POST /dut/{uuid}/issue`** : en-tête `Idempotency-Key` obligatoire ; `422` avec `errors` par champ exigé. Titulaire ou gestionnaire, structure vérifiée. Un DUT émis ne se modifie plus (`409` `dut.not_editable`).
- **`POST /dut/{uuid}/depart`** (`issued` → `in_transit`) et **`POST /dut/{uuid}/deliver`** (`in_transit` → `delivered`) : sans corps, titulaire ou gestionnaire. `409` `dut.invalid_transition` si c'est déjà fait, par exemple par le suivi du convoi : relire le dossier.
- **`POST /dut/{uuid}/cancel`** : un brouillon (tout membre) ou un DUT émis qui n'est pas parti (titulaire ou gestionnaire).
- **`GET /dut/{uuid}/pdf`** → `{ data: { download_url, expires_at } }`. `409` `dut.not_issued` avant l'émission et après une annulation, `409` `dut.pdf_pending` tant que le document se prépare.
- **`GET /dut/{uuid}/history`** : comme pour le BSC.
- **`GET /verify/dut/{token}`** (sans jeton d'accès) → `{ data: { reference, status, status_label, status_color, is_valid, issued_at, departure_at, carrier_name, tractor_plate, trailer_plate, origin, destination } }`. `is_valid` : `issued` ou `in_transit`. Ni chauffeur, ni marchandise, ni structure. Jeton inconnu : `404`. L'application lit le jeton à la fin de l'adresse du QR code.

## Précisions du module Convois (2026-12-20)

Points d'accès ouverts : `/convoys…`, `/vehicles`, `/checkpoints`, `/track/{token}` et `/telemetry/positions`. Ajouts compatibles. Règles : `domaine.md`, « Règles des convois ».

- **`GET /vehicles`** : véhicules de la structure active (`X-Organization` contrôlé), `filter[q]` (immatriculation, espaces et tirets ignorés), tri `plate` ou `created_at`, pagination `?page=`. Champs : `uuid`, `plate`, `type`, `type_label`, `tracked` (boîtier attribué par l'OIC ; son identifiant n'est jamais renvoyé), `active_convoy` (`null` ou `uuid` et `reference`), `created_at`.
- **`POST /vehicles`** : `{ plate, type? }` (`type` : `container_carrier`, `flatbed`, `tipper`, `tanker`, `reefer`). Titulaire ou gestionnaire, structure non suspendue. Immatriculation au format du DUT, mise en majuscules, unique dans la structure (`422` sur `plate`). `tracker_id` est ignoré : le boîtier est attribué par l'OIC.
- **`GET /checkpoints`** : points de contrôle et zones définis par l'OIC (`uuid`, `name`, `kind`, `kind_label`, `lat`, `lng`, `radius_m`), sans pagination. Sert à choisir la zone de destination.
- **`GET /convoys`** : convois de la structure active (`X-Organization` contrôlé), `filter[status]` (valeurs séparées par des virgules), `filter[q]` (référence, origine, destination). **Pagination par curseur** : `?page[size]=20&page[cursor]=…` (100 au plus), liens `links.next` et `meta.next_cursor`. Tri `created_at` ou `-created_at` (défaut).
- **Ressource** : `uuid`, `reference`, `organization`, `status`, `status_label`, `status_color`, `route` (`origin`, `destination`), `destination_zone` (`null` ou `uuid`, `name`), `escorted`, `eta`, `departed_at`, `arrived_at`, `last_position_at`, `progress` (`null` = inconnue ; elle n'est pas calculée aujourd'hui), `vehicles_count`, `actions` (`can_depart`, `can_arrive`, `can_cancel`, `can_share`), `created_at`, `updated_at`. Le détail (`GET /convoys/{uuid}`) ajoute `vehicles` (`uuid`, `plate`, `type`, `tracked`, `dut` : `null` ou `uuid` et `reference`, `arrived_at`, `last_position` : `null` ou `lat`, `lng`, `speed_kmh`, `heading`, `recorded_at`), `checkpoints` (points de passage franchis : `uuid`, `name`, `kind`, `passed_at`) et `events` (50 derniers : `type`, `type_label`, `checkpoint`, `occurred_at`, `minutes` pour un arrêt prolongé).
- **`POST /convoys`** : en-tête `Idempotency-Key` obligatoire, `X-Organization` contrôlé. Corps `{ origin, destination, eta?, destination_checkpoint_uuid?, vehicles: [ { vehicle_uuid, dut_uuid? } ] }`, de 1 à 50 véhicules. `eta` : ISO 8601, ou `2026-12-22T17:40` (heure d'Abidjan). Titulaire ou gestionnaire, structure vérifiée. `422` avec `errors` par véhicule (`vehicles.0.vehicle_uuid` : véhicule inconnu ou déjà dans un convoi en cours ; `vehicles.0.dut_uuid` : DUT d'une autre structure, ni émis ni en route, déjà dans un convoi en cours, ou immatriculation du tracteur différente). Réponse `201`, le détail.
- **`POST /convoys/{uuid}/depart`** (`planned` → `en_route`), **`/arrive`** (`en_route` ou `stopped` → `arrived`), **`/cancel`** (`planned` → `cancelled`) : sans corps, titulaire ou gestionnaire, structure non suspendue. `409` `convoy.invalid_transition` si le suivi l'a déjà fait : relire le convoi. Départ et arrivée font partir et arriver les DUT du convoi.
- **`GET /convoys/{uuid}/positions?since=`** : points du convoi postérieurs à `since` (ISO 8601 ; défaut : création du convoi), du plus ancien au plus récent, 1 000 au plus. Réponse `{ data: [ { vehicle: { uuid, plate }, positions: [ { lat, lng, speed_kmh, heading, recorded_at } ] } ], meta: { until, has_more } }`. Appeler de nouveau avec `since = meta.until` : toutes les 30 secondes pendant le trajet, aussitôt si `has_more`. Seuls les points reçus pendant la vie du convoi sont renvoyés.
- **`POST /convoys/{uuid}/share`** → `{ data: { url, token, expires_at } }` : lien de suivi valable 24 heures (à confirmer), titulaire ou gestionnaire. `409` `convoy.not_shareable` pour un convoi annulé ou arrivé.
- **`GET /track/{token}`** (sans jeton d'accès) → `{ data: { reference, status, status_label, status_color, route, eta, departed_at, arrived_at, last_position_at, vehicles_count, positions: [ { lat, lng, recorded_at } ], expires_at } }`. `positions` : dernière position de chaque véhicule, seulement en `en_route` ou `stopped`. Jamais d'immatriculation, de structure, de DUT ni de chauffeur. Lien expiré, falsifié ou convoi annulé : `404`.
- **Push** : `type=convoy`, `uuid`, et `event` (`departed`, `checkpoint_passed`, `long_stop`, `geofence_exit`, `arrived`), aux membres actifs de la structure.

### Ingestion des positions (`POST /telemetry/positions`)

- **Authentification** : `Authorization: Bearer <jeton>` d'un client `api_clients` de type `telemetry`, actif. Jeton créé par l'OIC (`php artisan portail:telemetry-client "<nom>"` ou administration), montré une seule fois. Sinon `401` `auth.unauthenticated`. Limite `portail.convoys.telemetry_requests_per_minute` (60, à confirmer) par client : `429` `rate_limited`. Accessible pendant la maintenance et sans en-têtes d'application.
- **Corps** : `{ positions: [ { tracker_id, lat, lng, speed_kmh?, heading?, recorded_at } ] }`, de 1 à 500 points. `lat` −90 à 90, `lng` −180 à 180, `speed_kmh` 0 à 300, `heading` 0 à 359, `recorded_at` ISO 8601 avec fuseau. Un lot mal formé est refusé en entier (`422`).
- **Réponse** `202` `{ data: { accepted, ignored } }`. Ignorés, sans erreur : boîtier inconnu ou d'un véhicule hors convoi en cours, point antérieur à la création du convoi, trop loin dans le futur, ou déjà reçu. Un lot rejoué n'a donc aucun effet : pas d'`Idempotency-Key`.
- **Traitement en file** (`ProcessConvoyPositions`) : départ, points de passage, arrêts prolongés, arrivée. Le format est celui du contrat ; un adaptateur propre au prestataire de télématique sera écrit quand l'OIC l'aura choisi.

| `code` ajouté | Statut |
| --- | --- |
| `convoy.invalid_transition`, `convoy.not_shareable` | 409 |

## Précisions du module Bourse de Fret (2026-12-21)

Points d'accès ouverts : `/freight…`. Ajouts compatibles : `POST /freight/offers/{uuid}/close`, `GET /freight/proposals`, `POST /freight/proposals/{uuid}/reject`, `GET /freight/capacities/mine`, `GET /freight/capacities/{uuid}`, `POST /freight/capacities/{uuid}/close`, droit `can.propose_freight` de `GET /me`. Règles : `domaine.md`, « Règles de la Bourse de Fret ».

- **`X-Organization` contrôlé** sur `GET /freight/offers`, `GET /freight/offers/mine`, `POST /freight/offers`, `POST /freight/offers/{uuid}/proposals`, `GET /freight/proposals`, `GET /freight/capacities`, `GET /freight/capacities/mine` et `POST /freight/capacities` : la proposition et les camions sont publiés au nom de la structure active, et les coordonnées dépendent d'elle.
- **Offre** (ressource) : `uuid`, `client_uuid` (structure de l'offre seulement), `reference`, `is_mine`, `organization` (`uuid`, `legal_name` ; structure de l'offre seulement, sinon `null`), `contact` (`null`, ou `legal_name`, `phone`, `email`, `city` de la structure qui publie, si la structure active est vérifiée ; `null` pour sa propre offre), `status`, `status_label`, `status_color`, `route` (`origin`, `destination`), `goods` (`type`, `description`, `weight_t`), `truck_type`, `truck_type_label`, `pickup_date` (`AAAA-MM-JJ`), `closing_at`, `budget_xof`, `proposals_count` (propositions non retirées), `cancellation_reason` (structure de l'offre seulement), `published_at`, `actions` (`can_edit`, `can_publish`, `can_cancel`, `can_close`, `can_propose`, `can_view_proposals`), `created_at`, `updated_at`. Le détail ajoute `missing_fields`, `my_proposal` (dernière proposition de la structure active, ou `null`) et `awarded_proposal` (pour la structure de l'offre et le transporteur retenu, sinon `null`).
- **`GET /freight/offers`** (place de marché) : offres ouvertes et non clôturées des structures vérifiées, y compris les siennes (`is_mine`). Filtres `filter[origin]`, `filter[destination]`, `filter[goods]` (marchandise ou description), `filter[truck_type]`, `filter[date]` (enlèvement à partir de cette date, `AAAA-MM-JJ`). Tri `published_at`, `closing_at`, `pickup_date`, `weight_t` (défaut `-published_at`). Pagination `?page=`.
- **`GET /freight/offers/mine`** : offres de la structure active, tous statuts ; `filter[status]`, `filter[q]` (référence, trajet, marchandise) ; tri `created_at`, `updated_at`, `published_at`, `pickup_date`, `reference`.
- **Saisie** : `POST /freight/offers` et `PATCH /freight/offers/{uuid}` reçoivent à plat, tous facultatifs : `origin`, `destination`, `goods_type`, `goods_description`, `weight_t`, `truck_type` (`container_carrier`, `flatbed`, `tipper`, `tanker`, `reefer`), `pickup_date` (`AAAA-MM-JJ`), `closing_at` (ISO 8601, ou `2026-12-22T18:00`, heure d'Abidjan), `budget_xof`. Seuls les champs présents changent ; `null` efface. `client_uuid` comme pour le BSC. Seul un brouillon se modifie (`409` `freight.not_editable`).
- **`POST /freight/offers/{uuid}/publish`** : en-tête `Idempotency-Key` obligatoire. `422` par champ exigé, sur `pickup_date` (date passée) et `closing_at` (passée, ou après le jour d'enlèvement). Titulaire ou gestionnaire, structure vérifiée.
- **`POST /freight/offers/{uuid}/cancel`** : brouillon (tout membre) ou offre ouverte (titulaire ou gestionnaire). Les propositions en attente sont refusées. **`/close`** : offre attribuée → `closed`, titulaire ou gestionnaire.
- **Proposition** (ressource) : `uuid`, `offer` (`uuid`, `reference`), `is_mine`, `carrier` (`null`, ou `legal_name`, `phone`, `email`, `city` selon la même règle que `contact` ; `null` pour sa propre proposition), `status`, `status_label`, `status_color`, `price_xof`, `trucks_count`, `message`, `actions` (`can_accept`, `can_reject`, `can_withdraw`), `created_at`, `updated_at`.
- **`GET /freight/offers/{uuid}/proposals`** : toutes les propositions pour la structure de l'offre ; pour un transporteur, celles de ses structures seulement. Plus récentes d'abord, sans pagination.
- **`POST /freight/offers/{uuid}/proposals`** : `{ price_xof, trucks_count?, message? }`, en-tête `Idempotency-Key` obligatoire. Réponse `201`. `403` sans profil transporteur, rôle ou vérification ; `409` `freight.own_offer`, `freight.offer_closed`, `freight.proposal_exists`.
- **`GET /freight/proposals`** : propositions de la structure active, `filter[status]`, tri `created_at` (défaut `-created_at`), pagination `?page=`.
- **`POST /freight/proposals/{uuid}/accept`** (en-tête `Idempotency-Key` obligatoire) et **`/reject`** : structure de l'offre, titulaire ou gestionnaire, structure vérifiée, avant la clôture. L'acceptation attribue l'offre et refuse les autres propositions en attente. **`/withdraw`** : transporteur, titulaire ou gestionnaire. `409` `freight.invalid_transition` si la proposition n'est plus en attente, `freight.offer_closed` si l'offre ne reçoit plus de décision.
- **Camions disponibles** (ressource) : `uuid`, `is_mine`, `organization` (structure seulement), `contact`, `status`, `status_label`, `status_color`, `route` (`origin`, `destination`), `truck_type`, `truck_type_label`, `capacity_t`, `trucks_count`, `available_from`, `available_to`, `cancellation_reason` (structure seulement), `actions` (`can_close`), `created_at`, `updated_at`.
- **`GET /freight/capacities`** : camions `open` des structures vérifiées, encore disponibles ; filtres `filter[origin]`, `filter[destination]`, `filter[truck_type]`, `filter[date]` (disponibles ce jour-là) ; tri `available_from`, `created_at`, `capacity_t` (défaut `available_from`). **`/mine`** : ceux de la structure active, `filter[status]`.
- **`POST /freight/capacities`** : `{ origin, destination?, truck_type, capacity_t, trucks_count?, available_from, available_to? }`, en-tête `Idempotency-Key` obligatoire, réponse `201`. `available_from` : aujourd'hui au plus tôt ; `available_to` : pas avant `available_from`. **`POST /freight/capacities/{uuid}/close`** : `open → taken`.
- **Push** : `type=freight`, `uuid` (offre ; camions pour `capacity_moderated`) et `event` (`proposal_received`, `proposal_accepted`, `proposal_rejected`, `offer_expired`, `offer_moderated`, `capacity_moderated`).

| `code` ajouté | Statut |
| --- | --- |
| `freight.invalid_transition`, `freight.not_editable`, `freight.own_offer`, `freight.offer_closed`, `freight.proposal_exists` | 409 |

## Précisions du module Services de terrain (2026-12-22)

Points d'accès ouverts : `/field-requests…` et `/parkings`. Ajouts compatibles : `GET /field-requests/{uuid}/history`, `payable_type` = `field_request` dans `POST /payments`. Règles : `domaine.md`, « Règles des services de terrain ».

- **`X-Organization` contrôlé** sur `GET /field-requests` et `POST /field-requests`.
- **Saisie** : `POST /field-requests` reçoit `type` (`parking`, `bonded_warehouse`, `transit`, `escort`, obligatoire, jamais modifié ensuite), `requested_for` (date souhaitée : `2026-12-22`, `2026-12-22T06:00`, heure d'Abidjan, ou ISO 8601 avec fuseau), `details` (objet) et `client_uuid`. `PATCH /field-requests/{uuid}` : `requested_for` et `details`, un brouillon seulement (`409` `field_request.not_editable`). Seules les clés présentes changent, `null` efface ; une clé d'un autre type et tout autre champ (`status`, `amount_xof`…) sont ignorés. Erreurs sur `requested_for` et `details.<clé>`.
- **`details` par type** — `parking` : `parking_uuid` (voir `GET /parkings`), `trucks_count`, `plates` (liste, ou texte séparé par des virgules ; format du DUT, mis en majuscules), `dut_uuid` ; `bonded_warehouse` : `goods`, `weight_t`, `volume_m3`, `duration` (`one_month`, `three_months`, `six_months`, `over_six_months`), `bsc_uuid` ; `transit` : `declaration_number`, `from_location`, `to_warehouse`, `containers_count`, `bsc_uuid` ; `escort` : `from`, `to`, `vehicles_count`, `goods`, `convoy_uuid`, `dut_uuid`. Liens : DUT émis ou en route, BSC envoyé et ni refusé ni annulé, convoi pas encore parti et sans autre demande d'escorte ouverte, de la même structure ; parc ouvert.
- **Réponse** : `uuid`, `client_uuid`, `reference` (`PARC-`, `ERD-`, `TRS-`, `ESC-`), `organization`, `type`, `type_label`, `status`, `status_label`, `status_color`, `requested_for`, `details` (valeurs enregistrées, sans les liens ; `duration_label`), `parking` (`null` ou `uuid`, `name`, `site`, `site_label`), `bsc`, `dut`, `convoy` (`null` ou `uuid`, `reference`), `amount_xof` (fixé par l'OIC à la confirmation ; `null` = rien à payer en ligne), `rejection_reason`, `actions` (`can_edit`, `can_submit`, `can_cancel`, `can_pay`), `submitted_at`, `confirmed_at`, `created_at`, `updated_at`. Le détail ajoute `missing_fields` (`requested_for`, `details.<clé>`), `payment` (dernier paiement ou `null`), `escort_mission` (`null` ou `status`, `status_label`, `status_color`, `team_label`, `departure_at`, `route` ; jamais le rapport), `parking_stays` (`uuid`, `plate`, `checked_in_at`, `checked_out_at`) et `warehouse_lots` (`uuid`, `description`, `weight_t`, `volume_m3`, `entered_at`, `released_at`, `released` : totaux sortis, `batches`).
- **Liste** : `filter[type]`, `filter[status]` (valeurs séparées par des virgules), `filter[q]` (référence, marchandise, trajet, déclaration, entrepôt), `sort` = `created_at`, `updated_at`, `submitted_at`, `requested_for` ou `reference` (défaut `-created_at`), pagination `?page=`.
- **`POST /field-requests/{uuid}/submit`** : en-tête `Idempotency-Key` obligatoire ; titulaire ou gestionnaire, structure vérifiée. `422` par champ exigé, `requested_for` passé, plus d'immatriculations que de camions, lien devenu invalide.
- **`POST /field-requests/{uuid}/cancel`** : brouillon (tout membre) ; demande envoyée ou confirmée (titulaire ou gestionnaire) avant le jour souhaité. `409` `field_request.past_due`, `field_request.started` (prestation commencée), `payment.already_paid`, `field_request.invalid_transition`.
- **`GET /field-requests/{uuid}/history`** : comme pour le BSC.
- **`GET /parkings`** (sans jeton d'accès) : parcs ouverts, `uuid`, `name`, `site`, `site_label`, `address`, `lat`, `lng`, `opening_hours`, `capacity`, `occupied`, `available`. `capacity` et `available` sont `null` tant que l'OIC n'a pas fourni la capacité.
- **Paiement** : `POST /payments` avec `payable_type` = `field_request`, quand `actions.can_pay` est vrai. Un paiement confirmé ne change pas le statut de la demande.
- **Push** : `type=field_request`, `uuid` et `status` (`confirmed`, `rejected`), au créateur (ou aux titulaires et gestionnaires s'il n'est plus membre).

| `code` ajouté | Statut |
| --- | --- |
| `field_request.invalid_transition`, `field_request.not_editable`, `field_request.past_due`, `field_request.started` | 409 |

## Précisions du module Carte du chargeur (2026-12-23)

Points d'accès ouverts : `/shipper-card…` et `/verify/card/{token}`. Ajouts compatibles : `POST /shipper-card` (première demande), `payable_type` = `shipper_card` dans `POST /payments`. Règles : `domaine.md`, « Règles de la carte du chargeur ».

- **`GET /shipper-card`** (structure active, `X-Organization` contrôlé) → `{ data: carte | null, meta: { can_request, fee_xof, validity_months } }`. `fee_xof` et `validity_months` sont `null` tant que l'OIC ne les a pas fournis.
- **Carte** : `uuid`, `number` (`null` avant l'émission), `organization` (`uuid`, `legal_name`), `status`, `status_label`, `status_color`, `issued_at`, `expires_at`, `days_left` (jours d'Abidjan avant l'échéance, négatif après, `null` avant l'émission), `is_valid`, `request` (`null`, ou `kind` = `first` | `renewal`, `requested_at`, `amount_xof` — `null` : rien à payer en ligne —, `is_paid`), `suspension_reason`, `verification_url` (contenu du QR code, `null` avant l'émission), `payment` (dernier paiement de la demande en cours, ou `null`), `actions` (`can_request_renewal`, `can_pay`, `can_download_pdf`), `created_at`, `updated_at`.
- **`POST /shipper-card`** : en-tête `Idempotency-Key` obligatoire, sans corps ; titulaire ou gestionnaire, structure vérifiée. `201` et la carte `pending`. `409` `shipper_card.already_exists` si la structure a déjà une carte.
- **`POST /shipper-card/renew`** : en-tête `Idempotency-Key` obligatoire, sans corps ; mêmes droits. `200` et la carte (statut inchangé, `request.kind` = `renewal`). `404` sans carte, `409` `shipper_card.invalid_transition` (carte en attente ou suspendue), `409` `shipper_card.renewal_pending`. Le renouvellement est conclu par l'OIC.
- **Paiement** : `POST /payments` avec `payable_type` = `shipper_card` et `payable_uuid` = `uuid` de la carte, quand `actions.can_pay` est vrai.
- **`GET /shipper-card/pdf`** → `{ data: { download_url, expires_at } }`. `404` sans carte, `409` `shipper_card.no_document` (carte en attente, suspendue ou expirée), `409` `shipper_card.pdf_pending` (`retry_after`) tant que le document se prépare.
- **`GET /verify/card/{token}`** (sans jeton d'accès) → `{ data: { number, organization_name, status, status_label, status_color, is_valid, issued_at, expires_at } }`. Jeton inconnu : `404`.
- **Push** : `type=shipper_card`, `uuid`, et `event` (`issued`, `renewed`, `suspended`, `reactivated`, `expired`, `reminder`) ; `days` pour un rappel (J-60, J-30, J-7, au titulaire).

| `code` ajouté | Statut |
| --- | --- |
| `shipper_card.invalid_transition`, `shipper_card.already_exists`, `shipper_card.renewal_pending`, `shipper_card.payment_required`, `shipper_card.no_document`, `shipper_card.pdf_pending` | 409 |

Compléments du 2026-12-23 (ajouts compatibles, avant la publication de tout client ; décisions prises par l'OIC dans l'administration, aucune route nouvelle) :

- **Statut `refused`** : l'OIC a refusé la première demande. `refusal_reason` (nouveau champ de la carte, `null` sinon) porte le motif à afficher. `number`, `verification_url` et `request` sont `null`, toutes les `actions` sont fausses, et `meta.can_request` redevient vrai (titulaire ou gestionnaire, structure vérifiée) : `POST /shipper-card` renvoie alors `201` et **la même carte** (même `uuid`) repassée à `pending`, `refusal_reason` effacé. L'application doit afficher ce statut (`status_label`, `status_color`) et le motif ; un `status` inconnu se traite comme une carte sans action.
- **Renouvellement clos par l'OIC** (ou par une suspension, s'il n'était pas payé) : `request` redevient `null`, le statut ne change pas ; `refusal_reason` porte le motif d'une clôture par l'agent (`null` après une suspension, dont le motif est `suspension_reason`). `actions.can_request_renewal` redevient vrai si la carte le permet.
- **Carte émise au guichet** : la structure trouve une carte `active` sans l'avoir demandée.
- **Push** : `event` peut aussi valoir `refused` et `renewal_closed`.

## Précisions des modules Séminaires et Observatoire (2026-12-23)

Points d'accès ouverts : `/seminars…` et `/observatory…`. Ajouts compatibles : `GET /seminars/{uuid}`, `GET /seminars/registrations/{uuid}`, `GET /seminars/registrations/{uuid}/certificate`, `GET /observatory/publications/{uuid}/download`, `payable_type` = `seminar_registration` dans `POST /payments`. Règles : `domaine.md`, « Règles des séminaires » et « Règles de l'Observatoire ».

- **`GET /seminars`** (sans jeton ; avec un jeton, `actions` est calculé pour la structure active) : sessions publiées qui ne sont pas terminées, annulées comprises (`is_cancelled`). Filtres `filter[kind]`, `filter[city]` ; tri `starts_at` (défaut) ou `-starts_at` ; pagination `?page=`.
- **Session** (ressource) : `uuid`, `kind`, `kind_label`, `title`, `description` (langue de `Accept-Language`, repli sur le français), `city`, `venue`, `starts_at`, `ends_at`, `capacity` (`null` : places non comptées), `seats_left` (`null` si `capacity` est `null`), `fee_xof` (`null` : rien à payer en ligne), `is_cancelled`, `cancellation_reason`, `registration_open`, `cancellation_deadline` (limite d'annulation par le chargeur), `actions` (`can_register`). `GET /seminars/{uuid}` : même ressource, `404` pour une session non publiée.
- **`POST /seminars/{uuid}/registrations`** : `{ participant_name, participant_email, participant_phone? }`, en-tête `Idempotency-Key` obligatoire, `X-Organization` contrôlé (inscription au nom de la structure active). Titulaire ou gestionnaire, structure vérifiée (`403`). `201` et l'inscription. `409` `seminar.registration_closed` (session retirée, annulée ou commencée), `seminar.full`, `seminar.already_registered` (même e-mail déjà inscrit à la session), `422` par champ.
- **Inscription** (ressource) : `uuid`, `reference`, `session` (`uuid`, `title`, `kind`, `city`, `starts_at`, `ends_at`, `is_cancelled`), `organization` (`uuid`, `legal_name`), `participant` (`name`, `email`, `phone`), `status`, `status_label`, `status_color`, `amount_xof` (`null` : rien à payer en ligne), `is_paid`, `payment` (dernier paiement ou `null`), `cancellation_reason`, `cancellation_deadline`, `certificate_ready`, `actions` (`can_cancel`, `can_pay`, `can_download_certificate`), `confirmed_at`, `attended_at`, `cancelled_at`, `created_at`, `updated_at`.
- **`GET /seminars/registrations`** : inscriptions de la structure active (`X-Organization` contrôlé), `filter[status]` (valeurs séparées par des virgules), `filter[session]` (`uuid`), tri `created_at` (défaut `-created_at`), pagination `?page=`. **`GET /seminars/registrations/{uuid}`** : une inscription (`404` hors de ses structures).
- **`DELETE /seminars/registrations/{uuid}`** : annulation par le chargeur, sans corps ; `200` et l'inscription `cancelled`. `409` `seminar.cancellation_closed` (moins de 48 heures avant le début, à confirmer), `payment.already_paid`, `seminar_registration.invalid_transition`.
- **Paiement** : `POST /payments` avec `payable_type` = `seminar_registration`, quand `actions.can_pay` est vrai ; le paiement confirmé confirme l'inscription.
- **`GET /seminars/registrations/{uuid}/certificate`** → `{ data: { download_url, expires_at } }`. `409` `seminar.no_certificate` (participant non présent), `seminar.certificate_pending` (`retry_after`).
- **`GET /observatory/publications`** (sans jeton : publications publiques ; avec un jeton de chargeur à l'e-mail vérifié : aussi les publications réservées) : `filter[kind]`, tri `-published_at` (défaut) ou `published_at`, pagination `?page=`. Ressource : `uuid`, `kind`, `kind_label`, `title`, `summary`, `published_at`, `is_public`, `file` (`null` ou `mime_type`, `size`), `download_url` (adresse signée de 15 minutes ; pour une publication réservée, à appeler avec le jeton).
- **`GET /observatory/indicators`** (sans jeton) : `filter[mode]` (`maritime`, `port`, `road`), `filter[key]`, `filter[from]`, `filter[to]` (`AAAA-MM`). Réponse `{ data: [ { mode, mode_label, key, label, unit, source, points: [ { period, value } ] } ] }`, triée par mode et indicateur, sans pagination ; `value` est un nombre.
- **Push** : `type=seminar`, `uuid` (inscription), `event` (`registered`, `confirmed`, `cancelled`, `refused`, `session_cancelled`, `reminder`, `certificate_ready`).

| `code` ajouté | Statut |
| --- | --- |
| `seminar_registration.invalid_transition`, `seminar.registration_closed`, `seminar.full`, `seminar.already_registered`, `seminar.cancellation_closed`, `seminar.no_certificate`, `seminar.certificate_pending` | 409 |

## Précisions du module Assistance (2026-12-23)

Points d'accès ouverts : `POST /tickets` (jeton facultatif), `GET /tickets`, `GET /tickets/{uuid}`, `POST /tickets/{uuid}/messages`. Ajouts compatibles : `POST /tickets/{uuid}/close`, téléchargement signé des pièces jointes, `payment.status` = `refunded` déjà prévu, code `payment.refunded`. Règles : `domaine.md`, « Règles de l'assistance ».

- **`POST /tickets`** : en-tête `Idempotency-Key` obligatoire. **Sans jeton** (invité) : `{ name, email, phone?, service?, subject, body }` ; `name` et `email` obligatoires ; pas de pièce jointe. **Avec un jeton de chargeur** (e-mail vérifié, membre d'une structure ; `X-Organization` contrôlé) : `{ service?, subject, body }` en JSON, ou en `multipart/form-data` avec `attachment` (PDF, JPEG, PNG, 5 Mo) ; nom, e-mail et téléphone viennent du compte, la structure est la structure active. Un jeton invalide donne `401`, un e-mail non vérifié `403` `auth.unverified`. `201` et le ticket. `422` par champ, `422` `ticket.rejected`, `429` `ticket.too_many` (`retry_after`). Pour un invité, la réponse ne contient que `uuid`, `reference`, `status`, `status_label`, `created_at` : le suivi se fait par le lien reçu par e-mail.
- **Ticket** (ressource) : `uuid`, `reference`, `organization` (`null` ou `uuid`, `legal_name`), `service` (`null` ou `slug`, `title`), `subject`, `body`, `status`, `status_label`, `status_color`, `requester` (`name`, `is_me`), `is_assigned` (un agent suit le ticket ; son nom n'est pas communiqué), `attachment` (`null` ou `name`, `mime_type`, `size`, `download_url` signée 15 minutes), `messages_count` (messages visibles), `last_message_at`, `actions` (`can_reply`, `can_close`), `resolved_at`, `closed_at`, `created_at`, `updated_at`. Le détail ajoute `messages` : `uuid`, `body`, `from_requester`, `author` (nom du demandeur, ou « Assistance OIC » pour un agent : le nom des agents n'est pas communiqué, à confirmer par l'OIC), `attachment`, `created_at`. **Les notes internes n'apparaissent jamais**, ni dans `messages`, ni dans `messages_count`.
- **`GET /tickets`** : tickets de la structure active (`X-Organization` contrôlé), `filter[status]` (valeurs séparées par des virgules), `filter[q]` (référence ou sujet), tri `created_at` ou `updated_at` (défaut `-updated_at`), pagination `?page=`. **`GET /tickets/{uuid}`** : `404` hors de ses structures.
- **`POST /tickets/{uuid}/messages`** : `{ body }`, `attachment` facultatif en `multipart/form-data`, en-tête `Idempotency-Key` obligatoire. `201` et le ticket à jour. Rouvre un ticket `resolved`. `409` `ticket.closed`.
- **`POST /tickets/{uuid}/close`** : sans corps ; `200` et le ticket `closed`. `409` `ticket.invalid_transition` s'il est déjà clos.
- **Push** : `type=ticket`, `uuid`, `event` (`opened`, `answered`, `in_progress`, `resolved`, `closed`).
- **Paiements** : un paiement remboursé par l'OIC a `status` = `refunded` ; son dossier ne se paie plus en ligne (`actions.can_pay` faux, `409` `payment.refunded`). Push `type=payment`, `event=refunded`. Envois ciblés de l'OIC : push `type=broadcast`, `uuid`.

| `code` ajouté | Statut |
| --- | --- |
| `ticket.invalid_transition`, `ticket.closed`, `payment.refunded` | 409 |
| `ticket.rejected` | 422 |
| `ticket.too_many` (avec `retry_after`) | 429 |
