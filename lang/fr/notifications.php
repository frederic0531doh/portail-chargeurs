<?php

return [
    'greeting' => 'Bonjour :name,',
    'salutation' => 'L’Office Ivoirien des Chargeurs',
    'open' => 'Ouvrir mon espace',
    'reason' => 'Motif : :reason',

    'verify_email' => [
        'subject' => 'Vérifiez votre adresse e-mail',
        'intro' => 'Confirmez votre adresse e-mail pour accéder au Portail des Chargeurs.',
        'action' => 'Vérifier mon adresse',
        'code' => 'Dans l’application mobile, saisissez le code **:code** (valable :minutes minutes).',
        'ignore' => 'Si vous n’avez pas créé de compte, ignorez cet e-mail.',
    ],

    'password_reset' => [
        'subject' => 'Réinitialisation de votre mot de passe',
        'intro' => 'Vous avez demandé à changer le mot de passe de votre compte.',
        'action' => 'Choisir un nouveau mot de passe',
        'code' => 'Saisissez le code **:code** dans l’application mobile (valable :minutes minutes).',
        'expires' => 'Ce lien est valable :minutes minutes.',
        'ignore' => 'Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail.',
    ],

    'organization' => [
        'verified' => [
            'title' => 'Votre structure est vérifiée',
            'body' => 'L’OIC a vérifié votre structure. Vous pouvez maintenant soumettre vos démarches en ligne.',
        ],
        'rejected' => [
            'title' => 'Votre structure n’a pas été validée',
            'body' => 'Corrigez les informations de votre structure, puis renvoyez votre demande.',
        ],
        'suspended' => [
            'title' => 'Votre structure est suspendue',
            'body' => 'Vos démarches en ligne sont suspendues. Vos dossiers restent consultables.',
        ],
        'to_review' => [
            'title' => 'Structure à vérifier',
            'body' => ':name attend la vérification de son compte.',
        ],
    ],
];
