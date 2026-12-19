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

    'staff_password_reset' => [
        'subject' => 'Choisissez un nouveau mot de passe',
        'intro' => 'Un super administrateur vous demande de choisir un nouveau mot de passe pour l’administration du Portail des Chargeurs. Vos sessions ont été fermées.',
        'ignore' => 'Si vous n’attendiez pas cet e-mail, prévenez un super administrateur.',
    ],

    'staff_two_factor_reset' => [
        'subject' => 'Votre double authentification a été retirée',
        'intro' => 'Un super administrateur a retiré la double authentification de votre compte. Vos sessions ont été fermées.',
        'next' => 'Connectez-vous dès que possible pour la réactiver : elle est obligatoire pour accéder à l’administration.',
        'action' => 'Me connecter',
        'ignore' => 'Si vous n’attendiez pas cet e-mail, prévenez aussitôt un super administrateur.',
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

    'bsc' => [
        'open' => 'Ouvrir le dossier',
        'amount' => 'Montant à payer : :amount',
        'no_fee' => 'Aucun frais n’est à payer pour ce dossier.',
        'to_review' => ['title' => 'BSC à instruire', 'body' => 'Le dossier :reference a été envoyé et attend votre contrôle.'],
        'incomplete' => ['title' => 'BSC à compléter', 'body' => 'L’OIC demande un complément pour le dossier :reference.'],
        'awaiting_payment' => ['title' => 'BSC à payer', 'body' => 'Le dossier :reference a été contrôlé. Il sera validé après votre paiement.'],
        'amount_corrected' => [
            'title' => 'Montant du BSC corrigé',
            'body' => 'Le montant à payer pour le dossier :reference a été corrigé : :amount.',
            'old_page' => 'Ce montant remplace le précédent. Si une page de paiement est déjà ouverte, fermez-la et reprenez le paiement depuis le dossier.',
        ],
        'validated' => ['title' => 'BSC validé', 'body' => 'Le dossier :reference est validé. Le document est disponible dans votre espace dès qu’il est prêt.'],
        'rejected' => ['title' => 'BSC refusé', 'body' => 'L’OIC a refusé le dossier :reference.'],
    ],

    'payment' => [
        'to_regularize' => [
            'title' => 'Paiement à régulariser',
            'body' => 'Le prestataire annonce :amount reçus pour le dossier :reference, mais ce paiement n’a pas pu être appliqué au dossier.',
            'identifier' => 'Identifiant du paiement : :uuid',
            'next' => 'Vérifiez ce paiement auprès du prestataire, puis régularisez-le avec le chargeur.',
            'open' => 'Ouvrir l’administration',
        ],
    ],
];
