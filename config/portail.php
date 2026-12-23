<?php

/*
| Portail des Chargeurs. Une valeur `null` signifie « [à fournir] » par l'OIC : ne rien inventer.
*/

return [

    'timezone' => 'Africa/Abidjan', // affichage seulement : la base reste en UTC
    'locales' => ['fr', 'en'],

    /*
    | Valeurs par défaut de la table `settings` (App\Models\Setting::get). Une ligne en base les remplace.
    */
    'settings' => [
        'contact' => [
            'name' => 'Office Ivoirien des Chargeurs',
            'address' => 'Treichville, rue Le Havre, Zone portuaire',
            'postal_box' => '01 BP 3709 Abidjan 01',
            'phone' => '+225 27 21 25 99 33',
            'email' => 'info@oic.ci',
        ],
        'links' => [
            'website' => 'https://oic.ci',
            'guce' => null, // [à fournir]
            'sysanev' => null, // [à fournir]
            'legal_notice' => null, // [à fournir]
            'privacy' => null, // [à fournir]
            'terms' => null, // [à fournir]
        ],
        'terms_version' => null, // [à fournir] version des conditions d'utilisation (texte : links.terms), 50 caractères
        'mobile_min_version' => null, // aucune version bloquée tant que la valeur est absente
        'mobile_update_urls' => ['ios' => null, 'android' => null], // [à fournir]
        'maintenance' => ['enabled' => false, 'message_fr' => null, 'message_en' => null, 'retry_after' => 600],
        'long_stop_minutes' => 30, // à confirmer par l'OIC
        'gps_retention_days' => null, // [à fournir]
        'shipper_card' => [
            'fee_xof' => null, // [à fournir] tarif de la carte et de son renouvellement ; null : rien à payer en ligne
            'validity_months' => null, // [à fournir] durée de validité ; null : échéance saisie par l'agent
        ],
    ],

    'auth' => [
        'password_min_length' => 10, // avec lettres et chiffres, pour tous les comptes
        'token_ttl_days' => 90, // glissants, à confirmer par l'OIC
        'staff_activation_ttl_hours' => 24, // premier lien d'un agent ; « mot de passe oublié » : auth.passwords.users.expire
        'code_ttl_minutes' => 15,
        'code_max_attempts' => 5,
        'attempts_per_minute' => 5,
        'password_check_attempts' => 5, // erreurs sur le mot de passe actuel, par compte, web et API ensemble
        'password_check_minutes' => 15,
    ],

    'api' => [
        'requests_per_minute' => 120,
        'idempotency_hours' => 24,
        'idempotency_lock_seconds' => 60,
    ],

    'bsc' => [
        'currencies' => ['EUR', 'USD', 'XOF'], // liste de la maquette, à confirmer par l'OIC
        'max_documents' => 20, // par dossier
        'max_document_kb' => 10240,
    ],

    // Documents à télécharger (procédures, guides, formulaires, textes) : PDF, Word, Excel. Taille à confirmer par
    // l'OIC ; `upload_max_filesize` et `post_max_size` de PHP doivent la permettre.
    'documents' => [
        'max_kb' => 20480,
    ],

    // Carte du chargeur : seuils du contrat (docs/portail/api.md). Tarif et durée : `settings.shipper_card`.
    'shipper_cards' => [
        'expiring_days' => 60, // active → expiring
        'reminder_days' => [60, 30, 7], // rappels au titulaire
    ],

    // Séminaires de formation : règles prudentes, à confirmer par l'OIC. Tarif : `seminar_sessions.fee_xof` ([à fournir]).
    'seminars' => [
        'cancellation_hours' => 48, // annulation par le chargeur jusqu'à ce délai avant le début
        'capacity_max' => 10000,
    ],

    // Observatoire : publications PDF et import CSV des indicateurs.
    'observatory' => [
        'max_kb' => 20480, // publication PDF
        'import_max_kb' => 2048, // fichier CSV
        'import_max_rows' => 5000, // lignes de données, en-tête non compris
        'import_ttl_minutes' => 30, // durée de l'aperçu avant son enregistrement
    ],

    /*
    | Assistance (docs/portail/domaine.md, « Règles de l'assistance »). Seuils prudents, à confirmer par l'OIC ;
    | délais cibles de réponse [à fournir].
    */
    'tickets' => [
        'subject_max' => 150,
        'body_max' => 5000,
        'attachment_max_kb' => 5120, // pièce jointe d'un chargeur ou d'un agent (PDF, JPEG, PNG)
        'per_user_per_hour' => 10, // ouvertures par compte de chargeur
        'guest_per_ip_per_hour' => 5, // ouvertures par un invité, par adresse IP
        'guest_per_email_per_day' => 3, // ouvertures par un invité, par adresse e-mail
        'guest_min_seconds' => 3, // délai minimal entre l'affichage du formulaire et l'envoi
        'guest_form_ttl_minutes' => 120, // au-delà, le formulaire est à recharger
        'guest_replies_per_hour' => 10, // réponses d'un invité, par ticket
        'guest_link_days' => 30, // validité du lien signé reçu par e-mail, renouvelé à chaque e-mail
        'auto_close_days' => 7, // ticket résolu sans réponse du demandeur : fermé par portail:close-tickets
    ],

    'organization' => [
        'max_documents' => 20, // pièces de vérification, par structure
        'max_document_kb' => 10240,
        'invitation_ttl_days' => 7,
        'invitations_per_hour' => 10, // envois et renvois, par structure
        'invitations_per_address_per_day' => 3, // par structure et par adresse invitée
        'invitation_retention_days' => 30, // après l'acceptation, l'annulation ou l'échéance
    ],

    /*
    | Convois et positions GPS. Seuils choisis par prudence, tous à confirmer par l'OIC ; le seuil d'arrêt prolongé
    | est `settings.long_stop_minutes`, la durée de conservation des positions `settings.gps_retention_days`.
    */
    'convoys' => [
        'max_vehicles' => 50, // par convoi
        'rest_speed_kmh' => 5, // en dessous : véhicule à l'arrêt
        'rest_radius_m' => 100, // sans vitesse transmise : déplacement en dessous duquel le véhicule est à l'arrêt
        'future_tolerance_minutes' => 5, // décalage d'horloge admis pour un point daté dans le futur
        'share_ttl_hours' => 24, // lien de suivi temporaire
        'telemetry_batch_size' => 500, // points par envoi
        'telemetry_requests_per_minute' => 60, // par client de télématique
        'positions_per_page' => 1000, // GET /convoys/{uuid}/positions
        'events_shown' => 50, // détail d'un convoi
    ],

    /*
    | Bourse de Fret (docs/portail/domaine.md, « Règles de la Bourse de Fret »). Règles prudentes, à confirmer par l'OIC.
    */
    'freight' => [
        'carrier_profiles' => ['carrier'], // profils (ShipperProfile) qui proposent des camions et répondent aux offres
    ],

    /*
    | Connecteurs externes. `fake` simule le service et reste refusé en production ; aucun connecteur réel n'existe
    | encore : prestataire de paiement et accès au GUCE [à fournir].
    */
    'connectors' => [
        'payment' => env('PORTAIL_PAYMENT_GATEWAY', 'fake'),
        'guce' => env('PORTAIL_GUCE_CLIENT', 'fake'),
    ],

    // Super administrateur créé par StaffSeeder
    'admin' => [
        'email' => env('PORTAIL_ADMIN_EMAIL'),
        'password' => env('PORTAIL_ADMIN_PASSWORD'),
    ],

    // Compte de DemoSeeder (local uniquement). Sans valeur : mot de passe aléatoire, jamais affiché.
    'demo' => [
        'password' => env('PORTAIL_DEMO_PASSWORD'),
    ],

];
