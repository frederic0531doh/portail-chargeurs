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
    ],

    'auth' => [
        'password_min_length' => 10, // avec lettres et chiffres, pour tous les comptes
        'token_ttl_days' => 90, // glissants, à confirmer par l'OIC
        'code_ttl_minutes' => 15,
        'code_max_attempts' => 5,
        'attempts_per_minute' => 5,
    ],

    'api' => [
        'requests_per_minute' => 120,
        'idempotency_hours' => 24,
        'idempotency_lock_seconds' => 60,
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
