# Écrans web du portail — maquette, routes et vues

Source : `docs/portail/maquette/*.dc.html` (canevas « Maquette Portail des Chargeurs OIC », style **version moderne** du site de l'OIC). URL en français ; anglais par préfixe `/en` (même nom de route, sélecteur FR | EN).

## Espace invité (sans compte)

| Écran | Source maquette | Route | Nom | Vue Blade | Données |
| --- | --- | --- | --- | --- | --- |
| Accueil du portail | `Main.dc.html` | `/` | `home` | `portail/home.blade.php` | `Service` (12, filtre catégorie), `Notice` |
| Fiche service (modèle, exemple BSC) | `Invite-Service.dc.html` | `/services/{service:slug}` | `services.show` | `portail/services/show.blade.php` | `Service` + `ServiceStep`, `ServiceRequirement`, `Faq`, `Document` |
| Liste des services | (section `#services` de l'accueil) | `/services` | `services.index` | redirection vers `home#services` ou page dédiée | `Service` |
| Connexion / création de compte | `Invite-Connexion.dc.html` | `/connexion`, `/inscription` | `login`, `register` | `portail/auth/login.blade.php`, `register.blade.php` (onglets) | — |
| Mot de passe oublié, nouveau mot de passe (chargeurs et agents), vérification e-mail | (même habillage que la connexion) | `/mot-de-passe-oublie`, `/reinitialiser-mot-de-passe/{token}`, `/verification-email` | `password.request`, `password.reset`, `verification.notice` | `portail/auth/*` | — |
| Aide / ticket invité | sans maquette (l'ancre `#aide` de l'accueil y renvoie) | `/aide` | `help` | `portail/help.blade.php` | `Setting` (`contact`), `Faq`, `Service` ; `Ticket` à venir |
| Vérification DUT / carte (QR) | — | `/verifier/dut/{token}`, `/verifier/carte/{token}` | `verify.dut`, `verify.card` | `portail/verify-dut.blade.php`, `portail/verify.blade.php` (aperçu de la carte) | `DutVerification`, `ShipperCard` |

## Espace chargeur (connecté, middleware `auth`, `verified`, `shipper`)

Préfixe `/espace`, layout `layouts/portail-app` (menu latéral `AppSidebar` + barre supérieure `AppTopbar`).

| Écran | Source maquette | Route | Nom | Vue | Données |
| --- | --- | --- | --- | --- | --- |
| Tableau de bord | `App-TableauDeBord.dc.html` | `/espace` | `app.dashboard` | `portail/app/dashboard.blade.php` | compteurs, dossiers récents, convois actifs, carte |
| BSC et DUT en ligne (onglets) | `App-Documents.dc.html` | `/espace/bsc`, `/espace/bsc/nouveau`, `/espace/bsc/{bsc:uuid}` ; `/espace/dut…` | `app.bsc.*`, `app.dut.*` | `portail/app/documents/*` | `BscRequest`, `DutDocument` |
| Demande de BSC en 5 étapes | `App-Documents.dc.html` (onglet BSC) | `/espace/bsc/{uuid}/etape/{n}` | `app.bsc.step` | `portail/app/documents/bsc-step.blade.php` | étapes : Expédition, Marchandises, Pièces jointes, Paiement, Validation ; brouillon enregistré à chaque étape |
| DUT : formulaire, récapitulatif avant émission, fiche | `App-Documents.dc.html` (onglet DUT) pour le formulaire | `/espace/dut/nouveau`, `/espace/dut/{uuid}/modification`, `/espace/dut/{uuid}/verification`, `/espace/dut/{uuid}` | `app.dut.create`, `.edit`, `.review`, `.show` | `portail/app/documents/dut-*.blade.php` | `DutDocument` ; droits : `DutAbilities::for()` |
| Géolocalisation des convois | `App-Geolocalisation.dc.html` | `/espace/convois`, `/espace/convois/{convoy:uuid}` | `app.convoys.*` | `portail/app/convoys/*` | `Convoy`, positions (interrogation 30 s), événements |
| Bourse de Fret | `App-BourseFret.dc.html` | `/espace/fret` (onglets offres / camions / mes publications) | `app.freight.*` | `portail/app/freight/*` | `FreightOffer`, `FreightCapacity`, `FreightProposal` |
| Services de terrain | `App-ServicesTerrain.dc.html` | `/espace/terrain/{type?}` (`parcs`, `entrepot`, `transit`, `escorte`) | `app.field.*` | `portail/app/field/*` | `FieldRequest`, `Parking` |
| Carte du chargeur, SYSANEV, séminaires, Observatoire | `App-CarteChargeur.dc.html` | `/espace/carte`, ancres `#sysanev`, `#seminaires`, `#observatoire` | `app.card`, `app.seminars.*` | `portail/app/card.blade.php` | `ShipperCard`, `SeminarSession`, `ObservatoryPublication` |
| Notifications, assistance | (à décliner dans le même style) | `/espace/notifications`, `/espace/assistance` | `app.notifications`, `app.tickets.*` | `portail/app/*` | — |
| Mon profil | (sans maquette, même style) | `/espace/profil` | `app.profile` ; envois Fortify | `portail/app/profile.blade.php` | `User` |
| Ma structure : statut, informations contrôlées, coordonnées, pièces, membres | (sans maquette, même style) | `/espace/structure` ; envois sous `/espace/structure/{organization:uuid}/…` | `app.organization`, `app.organization.*` | `portail/app/organization.blade.php`, `portail/app/organization/*` | `Organization`, `OrganizationDocument`, `OrganizationInvitation` ; droits : `OrganizationAbilities::for()` |
| Invitation à rejoindre une structure | (sans maquette, style de la connexion) | `/invitation/{token}`, hors `/espace` | `invitation.*` | `portail/auth/invitation.blade.php` | en-têtes privés (`KeepAddressPrivate`), aucune ressource externe |
| Compte sans structure (403 de l’espace) | (sans maquette, style de la connexion) | toute page `/espace` | — | `portail/auth/no-organization.blade.php`, par `errors/403.blade.php` | — |

## Composants communs

| Source maquette | Composant Blade |
| --- | --- |
| `PortalHeader.dc.html` | `components/portail/header.blade.php` (prop `active` : Accueil, Services, Procédures, Aide) |
| `PortalFooter.dc.html` | `components/portail/footer.blade.php` |
| `AppSidebar.dc.html` | `components/portail/sidebar.blade.php` (prop `active` : `dash`, `bsc`, `dut`, `fret`, `geo`, `sysanev`, `parc`, `erd`, `transit`, `esc`, `carte`, `form`, `otl` ; compteurs réels) |
| `AppTopbar.dc.html` | `components/portail/topbar.blade.php` (recherche globale, FR | EN, notifications, utilisateur) |
| Styles | `resources/css/portail/tokens.css` + `portail.css` (classes `ep-*`, `pt-*`, `sb-*`, `tb-*`, `kpi`, `st--*`, `dt`, `mx-*`) |

## Liens de la maquette

`Main.dc.html` → `route('home')` · `Invite-Service.dc.html` → `route('services.show', $service)` · `Invite-Connexion.dc.html` → `route('login')` / `route('register')` · `App-TableauDeBord.dc.html` → `route('app.dashboard')` · `App-Documents.dc.html` → `route('app.bsc.index')` (ou `app.dut.index`) · `App-Geolocalisation.dc.html` → `route('app.convoys.index')` · `App-BourseFret.dc.html` → `route('app.freight.index')` · `App-ServicesTerrain.dc.html` → `route('app.field.index')` · `App-CarteChargeur.dc.html` → `route('app.card')`. Les `href="#"` restent à brancher (liens externes dans `settings`).
