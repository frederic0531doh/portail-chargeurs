# Cycles de vie (statuts et transitions)

Chaque transition est une **action métier** dans `app/Actions/<Module>/` (ex. `SubmitBscRequest`, `RequestBscComplement`, `ValidateBscRequest`). L'action vérifie la transition autorisée, la policy, écrit `status_histories`, journalise et déclenche l'événement qui envoie les notifications (base + e-mail + push mobile). Le web, l'API et l'admin appellent la même action.

Légende : **C** = chargeur (web ou mobile), **A** = agent OIC (admin), **S** = système (tâche planifiée, webhook, télématique).

## Compte chargeur (structure)

```
pending ──A valider──▶ verified ──A suspendre──▶ suspended ──A réactiver──▶ verified
   └──A refuser (motif)──▶ rejected ──C corriger et renvoyer──▶ pending
verified ──C changer une information contrôlée──▶ pending
```
| Transition | Action (`App\Actions\Organization`) | Permission |
| --- | --- | --- |
| `pending` → `verified`, si aucune pièce n'est à contrôler ni refusée sans remplacement | `VerifyOrganization` | `review` |
| `pending` → `rejected` | `RejectOrganization` | `review` |
| `verified` → `suspended`, `suspended` → `verified` | `SuspendOrganization`, `ReactivateOrganization` | `review` |
| `rejected` → `pending` | `ResubmitOrganization` | `resubmit` |
| `verified` → `pending` (raison sociale, profil, NCC ou RCCM) | `ChangeOrganizationIdentity` | `changeIdentity` |
| pièce → `accepted` ou `rejected` | `ReviewOrganizationDocument` | `review` (pièce) |

Invitation d'un membre : `pending ──C accepter──▶ accepted` ; `pending ──C annuler──▶ cancelled` ; `pending ──S échéance──▶ expired ──C renvoyer──▶ pending`.

Tant que la structure n'est pas `verified`, le chargeur peut consulter et préparer des brouillons, mais pas soumettre, payer ni voir les coordonnées de la Bourse de Fret.

## Compte d'un agent OIC

```
en attente d'activation ──agent choisit son mot de passe──▶ actif ──A désactiver (motif)──▶ désactivé ──A réactiver (motif)──▶ actif
```
Pas de colonne de statut ni de ligne dans `status_histories` : `users.is_active` et `users.email_verified_at`, journal dans `activity_logs`. Un agent en attente d'activation peut aussi être désactivé ; réactivé, il attend toujours son activation.

| Opération | Action (`App\Actions\Staff`) | Permission (`UserPolicy`) |
| --- | --- | --- |
| Créer, avec envoi du lien | `CreateStaffMember` | `createStaff` |
| Renvoyer le lien d'activation | `SendStaffActivationLink` | `sendActivationLink` |
| Modifier le nom, le téléphone, les rôles | `UpdateStaffMember` | `updateStaff` |
| Désactiver, réactiver | `DeactivateStaffMember`, `ReactivateStaffMember` | `deactivate`, `reactivate` |
| Envoyer un lien de nouveau mot de passe (compte actif et activé) | `SendStaffPasswordReset` | `sendPasswordReset` |
| Retirer la double authentification | `ResetStaffTwoFactor` | `resetTwoFactor` |

## BSC

```
draft ──C soumettre──▶ submitted ──A prendre en charge──▶ in_review
                                         ├──A demander un complément (motif)──▶ incomplete ──C compléter──▶ submitted
                                         ├──A valider avec un montant──▶ awaiting_payment ──S paiement confirmé──▶ validated
                                         │                                     └──A corriger en « sans frais » (motif)──▶ validated
                                         ├──A valider « sans frais »──▶ validated
                                         └──A refuser (motif)──▶ rejected
draft / incomplete ──C annuler──▶ cancelled
```
- **Valider** demande une décision de frais explicite : un montant en XOF, ou « sans frais ». Sans elle, la validation est refusée. La décision est inscrite au journal avec l'agent.
- `awaiting_payment` mène à `validated` par un paiement confirmé par le prestataire, ou par une correction des frais en « sans frais ». Un agent ne peut pas déclarer un dossier payé.
- **Corriger les frais** : en `awaiting_payment`, sans paiement confirmé, avec un motif (non montré au chargeur). Un nouveau montant ne change pas le statut ; les paiements en attente sont annulés et le chargeur prévenu. Dossier verrouillé d'abord, paiements ensuite, comme pour un paiement : entre une correction et une confirmation simultanées, la première passe et l'autre est refusée.
- `validated` : PDF du BSC généré en file, puis transmission au GUCE en file (connecteur `GuceClient`, à définir avec l'OIC). Une panne de l'un ou de l'autre ne défait pas la validation.
- Échec de la transmission au GUCE : visible des agents seulement, qui la relancent ; le chargeur lit « Transmission en cours ».
- **Refaire une demande** : `rejected` reste final ; le chargeur peut en tirer un nouveau brouillon, sans changer le dossier refusé (voir `domaine.md`).
- Pièces : `pending ──A──▶ accepted | rejected` (commentaire), corrigeable (`accepted ⇄ rejected`) tant que le dossier est `in_review`.

| Transition | Action (`App\Actions\Bsc`) | Permission |
| --- | --- | --- |
| création, modification | `CreateBscDraft`, `UpdateBscDraft`, `AddBscDocument`, `RemoveBscDocument` | `draft` (structure), `update` |
| `rejected` → nouveau dossier `draft` | `DuplicateBscRequest` | `duplicate` |
| `draft` / `incomplete` → `submitted` | `SubmitBscRequest` | `submit` |
| `draft` / `incomplete` → `cancelled` | `CancelBscRequest` | `cancel` |
| `submitted` → `in_review` | `TakeBscRequest` | `take` |
| (assignation) | `AssignBscRequest` | `assign` |
| `in_review` → `incomplete` | `RequestBscComplement` | `requestComplement` |
| `in_review` → `awaiting_payment` ou `validated` | `ValidateBscRequest` | `validate` |
| `in_review` → `rejected` | `RejectBscRequest` | `reject` |
| pièce → `accepted` ou `rejected` | `ReviewBscDocument` | `review` (pièce) |
| `awaiting_payment` → `validated` | `CompleteBscPayment` (système) | paiement confirmé |
| `awaiting_payment` (autre montant), ou → `validated` (« sans frais ») | `CorrectBscFees` | `correctFees` |
| (relance du PDF ou du GUCE, dossier `validated`) | `RetryBscPdf`, `ResendBscToGuce` | `retryDelivery` |
- Libellés : brouillon, soumis, en traitement, à compléter, en attente de paiement, validé, refusé, annulé. « À compléter » s'écarte de la maquette (« Pièce manquante »), par décision de l'utilisateur.

### Paiement

```
pending ──S confirmé──▶ paid ──▶ refunded
   ├──S échoué──▶ failed
   └──A montant dû corrigé──▶ cancelled
```
Un paiement réussi annoncé pour un paiement `failed` ou `cancelled` est refusé et signalé à `finance` et aux super administrateurs (voir `domaine.md`, §6).

## DUT

```
draft ──C émettre──▶ issued ──S/C départ──▶ in_transit ──S/C arrivée──▶ delivered
draft / issued ──C annuler──▶ cancelled
issued ──A annuler à la demande du chargeur (motif)──▶ cancelled
```
Le DUT émis porte un QR code (`qr_token`) vérifiable par les contrôles routiers sur une page publique `/verifier/dut/{token}`.

Aucun contrôle de l'OIC avant l'émission : le DUT n'a ni file d'instruction, ni prise en charge, ni attribution, ni paiement.

| Transition | Action (`App\Actions\Dut`) | Permission (`DutDocumentPolicy`) |
| --- | --- | --- |
| création, modification | `CreateDutDraft`, `UpdateDutDraft` | `draft` (structure), `update` |
| `draft` → `issued` | `IssueDutDocument` | `issue` |
| `issued` → `in_transit` | `MarkDutInTransit` | `track`, ou système (suivi du convoi) |
| `in_transit` → `delivered` | `MarkDutDelivered` | `track`, ou système |
| `draft` / `issued` → `cancelled` (chargeur) | `CancelDutDocument` | `cancel` |
| `issued` → `cancelled` (agent, motif) | `CancelDutOnRequest` | `cancelOnRequest` |
| (relance du PDF d'un DUT émis) | `RetryDutPdf` | `retryPdf` |

## Bourse de Fret

Offre : `draft ──C publier──▶ open ──C attribuer une proposition──▶ awarded ──C transport fait──▶ closed` ; `open ──S date de clôture dépassée──▶ expired` ; `draft / open ──C annuler──▶ cancelled` ; `open ──A modérer──▶ cancelled` (motif).
Proposition : `pending ──▶ accepted | rejected` (par le chargeur) ; `pending ──transporteur──▶ withdrawn`. L'acceptation d'une proposition refuse automatiquement les autres ; l'annulation, l'expiration ou le retrait d'une offre par l'OIC refusent ses propositions en attente.
Camions disponibles : `open ──C plus disponible──▶ taken` ; `open ──S fin de disponibilité──▶ expired` ; `open ──A modérer (motif)──▶ cancelled`.

| Transition | Action (`App\Actions\Freight`) | Permission |
| --- | --- | --- |
| création, modification d'un brouillon | `CreateFreightOffer`, `UpdateFreightOffer` | `draft` (structure), `update` |
| `draft` → `open` | `PublishFreightOffer` | `publish` |
| `draft` / `open` → `cancelled` (chargeur) | `CancelFreightOffer` | `cancel` |
| `open` → `cancelled` (agent, motif) | `ModerateFreightOffer` | `moderate` |
| `open` → `expired` | `ExpireFreightOffer` (système, `portail:expire-freight`) | — |
| `awarded` → `closed` | `CloseFreightOffer` | `close` |
| proposition créée (`pending`) | `SubmitFreightProposal` | `offerTransport` (structure active) |
| `pending` → `accepted` (offre → `awarded`, autres → `rejected`) | `AcceptFreightProposal` | `accept` (`FreightProposalPolicy`) |
| `pending` → `rejected` | `RejectFreightProposal` | `reject` |
| `pending` → `withdrawn` | `WithdrawFreightProposal` | `withdraw` |
| camions publiés (`open`) | `PublishFreightCapacity` | `offerTransport` (structure active) |
| `open` → `taken` | `CloseFreightCapacity` | `close` (`FreightCapacityPolicy`) |
| `open` → `expired` | `ExpireFreightCapacity` (système) | — |
| `open` → `cancelled` (agent, motif) | `ModerateFreightCapacity` | `moderate` |

Règles détaillées : `domaine.md`, « Règles de la Bourse de Fret ».

## Convois

```
planned ──S premier point GPS / C départ──▶ en_route ⇄ stopped (S arrêt > seuil) ──S arrivée dans la zone de destination──▶ arrived
planned ──C annuler──▶ cancelled
en_route / stopped ──C arrivée (faute de zone de destination ou de boîtier)──▶ arrived
```
Événements système : passage d'un point de contrôle, arrêt prolongé (seuil `settings.long_stop_minutes`, 30 min par défaut à confirmer), sortie de corridor (geofencing). Chaque événement crée une notification et, pour les alertes, une entrée dans la file « Alertes » de l'admin.

| Transition | Action (`App\Actions\Convoy`) | Permission (`ConvoyPolicy`) |
| --- | --- | --- |
| création (véhicules, DUT) | `CreateConvoy` | `create` (structure : titulaire ou gestionnaire, structure vérifiée) |
| `planned` → `en_route` | `DepartConvoy` | `track`, ou système (premier point GPS) |
| `en_route` → `stopped`, `stopped` → `en_route` | `StopConvoy`, `ResumeConvoy` | système seulement |
| `en_route` / `stopped` → `arrived` | `ArriveConvoy` | `track`, ou système (tous les véhicules suivis dans la zone de destination) |
| `planned` → `cancelled` | `CancelConvoy` | `track` |
| (lien de suivi temporaire) | `ShareConvoy` | `share` |
| (positions reçues) | `IngestPositions`, puis `ProcessConvoyPositions` en file | client de télématique |
| (alerte acquittée) | `AcknowledgeConvoyAlert` | `acknowledge` (`ConvoyEventPolicy`) |

Départ et arrivée entraînent ceux des DUT du convoi (`MarkDutInTransit`, `MarkDutDelivered`) : un DUT déjà parti ou arrivé est laissé tel quel. Aucune sortie de corridor n'est détectée tant qu'aucun corridor n'est défini (`[à fournir]`). Règles détaillées : `domaine.md`, « Règles des convois ».

## Demandes de terrain (parcs, entrepôt, transit, escorte)

```
draft ──C envoyer──▶ submitted ──A étudier──▶ in_review ──A confirmer──▶ confirmed ──A/S réaliser──▶ done
                                               └──A refuser (motif)──▶ rejected
draft / submitted / confirmed ──C annuler──▶ cancelled (avant l'échéance)
```
- Parc : `confirmed` réserve une place (aucune place n'est comptée tant que les capacités sont `[à fournir]`) ; l'entrée et la sortie (`parking_stays`) se saisissent dans l'admin, ce qui met à jour l'occupation.
- Escorte : `confirmed` crée une `escort_mission` et lie le convoi. La fin de la mission réalise la demande.
- Entrepôt : `confirmed` puis lots et sorties fractionnées.
- Annulation par le chargeur : avant le jour souhaité, et tant que la prestation n'a pas commencé ni été payée.

Mission d'escorte : `planned ──A départ──▶ in_progress ──A fin (rapport)──▶ done` ; `planned ──C annulation de la demande──▶ cancelled`.

| Transition | Action (`App\Actions\Field`) | Permission (`FieldRequestPolicy`) |
| --- | --- | --- |
| création, modification d'un brouillon | `CreateFieldRequest`, `UpdateFieldRequest` | `draft` (structure), `update` |
| `draft` → `submitted` | `SubmitFieldRequest` | `submit` |
| `draft` / `submitted` / `confirmed` → `cancelled` | `CancelFieldRequest` | `cancel` |
| `submitted` → `in_review` | `TakeFieldRequest` | `take` |
| (assignation) | `AssignFieldRequest` | `assign` |
| `in_review` → `confirmed` (montant facultatif ; escorte : mission et convoi) | `ConfirmFieldRequest` | `confirm` |
| `in_review` → `rejected` (motif) | `RejectFieldRequest` | `reject` |
| `confirmed` → `done` (parc, entrepôt, transit) | `CompleteFieldRequest` | `complete` |
| lots, sorties fractionnées | `AddWarehouseLot`, `ReleaseWarehouseLot` | `manageLots` |
| mission : équipe, départ, `planned` → `in_progress` → `done` | `UpdateEscortMission`, `StartEscortMission`, `FinishEscortMission` | `manageMission` |
| parcs (création, modification) | `SaveParking` | `manage` (`ParkingPolicy`) |
| entrée, sortie d'un camion | `CheckInTruck`, `CheckOutTruck` | `checkIn` (`ParkingPolicy`), `checkOut` (`ParkingStayPolicy`) |

Règles détaillées : `domaine.md`, « Règles des services de terrain ».

## Carte du chargeur

```
pending ──A émettre (après paiement si payant)──▶ active ──S J-60──▶ expiring ──S échéance──▶ expired
active / expiring / expired ──C demander le renouvellement (+ paiement si payant), A renouveler──▶ active (nouvelle échéance)
active / expiring ──A suspendre (motif)──▶ suspended ──A réactiver──▶ active | expiring | expired (selon l'échéance)
pending ──A refuser (motif, demande non payée)──▶ refused ──C nouvelle demande──▶ pending
(aucune carte) / refused ──A émettre au guichet (structure vérifiée)──▶ active
```

Un renouvellement demandé (statut inchangé) peut être clos par l'agent avec un motif, s'il n'est pas payé ; la suspension clôt un renouvellement non payé, un renouvellement payé reste ouvert jusqu'à la réactivation.

Le renouvellement est conclu par l'OIC (`account_officer`), après le paiement si un tarif est connu : la durée de validité est `[à fournir]`, aucune échéance n'est donc calculée seule. Rappels J-60, J-30 et J-7 au titulaire. Règles détaillées : `domaine.md`, « Règles de la carte du chargeur ».

## Séminaires

Inscription : `pending ──A confirmer──▶ confirmed ──A présence──▶ attended` (attestation PDF) ; `pending / confirmed ──C annuler──▶ cancelled`. Capacité vérifiée dans l'action.

```
(inscription C) ──▶ pending ──A confirmer (sans tarif) / S paiement confirmé (avec tarif)──▶ confirmed ──A présence (après le début)──▶ attended ──S──▶ attestation PDF
pending / confirmed ──C annuler (jusqu'à 48 h avant le début, non payée)──▶ cancelled
pending / confirmed ──A refuser (motif)──▶ cancelled
pending / confirmed ──A annuler la session (motif)──▶ cancelled
```

Session (sans colonne de statut) : créée non publiée ; `PublishSeminarSession` / `UnpublishSeminarSession` ; `CancelSeminarSession` (avant le début, définitive : `cancelled_at`).

| Transition | Action (`App\Actions\Seminar`) | Permission |
| --- | --- | --- |
| session : création, modification | `CreateSeminarSession`, `UpdateSeminarSession` | `create`, `update` (`SeminarSessionPolicy`) |
| session : publication, retrait | `PublishSeminarSession`, `UnpublishSeminarSession` | `publish` |
| session : annulation | `CancelSeminarSession` | `cancel` |
| session : suppression (jamais publiée, sans inscription) | `DeleteSeminarSession` | `delete` |
| (inscription) → `pending` | `RegisterSeminarParticipant` | `create` (`SeminarRegistrationPolicy`, structure) |
| `pending` → `confirmed` | `ConfirmSeminarRegistration` (agent), `SeminarRegistration::paymentConfirmed()` (système) | `confirm` |
| `pending` / `confirmed` → `cancelled` | `CancelSeminarRegistration` (chargeur), `RefuseSeminarRegistration` (agent, motif) | `cancel`, `refuse` |
| `confirmed` → `attended` | `RecordSeminarAttendance` | `recordAttendance` (`SeminarSessionPolicy`) |
| attestation | `GenerateSeminarCertificate` (file), `RegenerateSeminarCertificate` | `regenerateCertificate`, téléchargement `downloadCertificate` |
| export CSV | `ExportSeminarRegistrations` | `export` (`SeminarSessionPolicy`) |
| rappel de la veille | `RemindSeminarParticipants` (commande `portail:seminar-reminders`) | système |

Règles détaillées : `domaine.md`, « Règles des séminaires ».

## Paiements

`pending ──webhook prestataire──▶ paid | failed` ; `paid ──A rembourser──▶ refunded`. Le webhook est signé et idempotent (`provider_reference` + `idempotency_key`) ; le reçu PDF est généré à `paid`. Un dossier n'a jamais deux paiements confirmés (`paid_key`). Un montant différent de celui du dossier est refusé et journalisé. Après un échec, le chargeur peut lancer un nouveau paiement.

| Transition | Action (`App\Actions\Payment`) | Permission (`PaymentPolicy`) |
| --- | --- | --- |
| (création) → `pending` | `StartPayment` | `pay` (dossier) |
| `pending` → `paid` / `failed` | `RecordPaymentEvent` (webhook) | système |
| `pending` → `cancelled` | actions de correction du montant ou de clôture du dossier | système |
| `paid` → `refunded` (motif, référence du virement ; sans appel au prestataire, à confirmer par l'OIC) | `RecordPaymentRefund` | `refund` (`finance`, `super_admin`) |
| export comptable | `ExportPayments` | `export` |

Un remboursement ne change pas le statut du dossier payé et ne rouvre rien : le dossier ne se paie plus en ligne (`payment.refunded`) et les décisions refusées jusque-là pour `payment.already_paid` redeviennent possibles par leurs propres actions. Règles : `domaine.md`, « Règles des paiements ».

## Tickets

```
(ouverture C ou invité) ──▶ received ──A prendre / assigner / première réponse visible──▶ in_progress ──A résoudre──▶ resolved
received ──A résoudre──▶ resolved
resolved ──C ou invité répond──▶ in_progress
received / in_progress / resolved ──C ou invité clôt──▶ closed
resolved ──S 7 jours sans réponse du demandeur──▶ closed
```

| Transition | Action (`App\Actions\Ticket`) | Permission (`TicketPolicy`) |
| --- | --- | --- |
| (ouverture) → `received` | `OpenTicket` (chargeur), `OpenGuestTicket` (invité, protection contre les envois abusifs) | `create` (structure) ; aucune pour l'invité |
| `received` → `in_progress` | `TakeTicket`, `AssignTicket`, `AnswerTicket` (première réponse visible) | `take`, `assign`, `answer` |
| `received` / `in_progress` → `resolved` | `ResolveTicket` | `resolve` |
| `resolved` → `in_progress` | `ReplyToTicket` (réponse du demandeur ; `asGuest()` par le lien signé) | `reply` |
| → `closed` | `CloseTicket` (demandeur ; `asGuest()`), `CloseResolvedTickets` (commande `portail:close-tickets`, chaque jour à 6 h) | `close` ; système |
| note interne (sans changement de statut) | `AddTicketNote` | `addNote` |

`closed` est définitif : le demandeur ouvre un nouveau ticket. Règles : `domaine.md`, « Règles de l'assistance ».
