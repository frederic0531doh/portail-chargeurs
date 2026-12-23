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

    'staff_activation' => [
        'subject' => 'Votre compte d’agent sur le Portail des Chargeurs',
        'intro' => 'Un super administrateur a créé votre compte pour l’administration du Portail des Chargeurs. Choisissez votre mot de passe pour l’activer.',
        'action' => 'Choisir mon mot de passe',
        'expires' => 'Ce lien ne sert qu’une fois et est valable :hours heures. Ne le transmettez à personne. S’il a expiré, demandez-en un nouveau à un super administrateur.',
        'next' => 'À votre première connexion, vous activerez la double authentification avec une application sur votre téléphone : elle est obligatoire.',
    ],

    'staff_roles_changed' => [
        'subject' => 'Vos rôles d’agent ont changé',
        'intro' => 'Un super administrateur a modifié vos rôles dans l’administration du Portail des Chargeurs.',
        'roles' => 'Vos rôles sont maintenant : :roles.',
    ],

    'staff_deactivated' => [
        'subject' => 'Votre compte d’agent est désactivé',
        'intro' => 'Un super administrateur a désactivé votre compte pour l’administration du Portail des Chargeurs. Vos sessions ont été fermées et vous ne pouvez plus vous connecter.',
    ],

    'organization' => [
        'several' => 'Vous êtes membre de plusieurs structures. Si votre espace en affiche une autre, utilisez « Changer de structure » pour choisir « :organization ».',
        'verified' => [
            'title' => 'Votre structure est vérifiée',
            'body' => 'L’OIC a vérifié la structure « :organization ». Vous pouvez maintenant soumettre ses démarches en ligne.',
        ],
        'reactivated' => [
            'title' => 'Votre structure est réactivée',
            'body' => 'L’OIC a réactivé la structure « :organization ». Vous pouvez de nouveau soumettre ses démarches en ligne.',
        ],
        'rejected' => [
            'title' => 'Votre structure n’a pas été validée',
            'body' => 'L’OIC n’a pas validé la structure « :organization ». Corrigez ses informations, puis renvoyez votre demande.',
        ],
        'suspended' => [
            'title' => 'Votre structure est suspendue',
            'body' => 'L’OIC a suspendu la structure « :organization ». Ses démarches en ligne sont suspendues ; ses dossiers restent consultables.',
        ],
        'document_rejected' => [
            'title' => 'Une pièce de votre structure est refusée',
            'body' => 'L’OIC a refusé la pièce « :document » de la structure « :organization ». Remplacez-la dans les informations de cette structure.',
        ],
        'invitation' => [
            'subject' => 'Invitation sur le Portail des Chargeurs',
            'greeting' => 'Bonjour,',
            'intro' => 'La structure « :organization » vous invite à rejoindre son espace sur le Portail des Chargeurs, avec le rôle « :role ».',
            'account' => 'Si vous avez déjà un compte à cette adresse, connectez-vous pour accepter. Sinon, vous pourrez le créer.',
            'action' => 'Voir l’invitation',
            'expires' => 'Ce lien ne sert qu’une fois et est valable jusqu’au :date. Ne le transmettez à personne.',
            'ignore' => 'Si vous ne connaissez pas cette structure, ignorez cet e-mail.',
        ],
        'member_removed' => [
            'title' => 'Vous ne faites plus partie d’une structure',
            'body' => 'Un titulaire vous a retiré de la structure « :organization » : vous n’avez plus accès à ses dossiers.',
            'contact' => 'Si vous pensez qu’il s’agit d’une erreur, contactez un titulaire de cette structure.',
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

    'dut' => [
        'open' => 'Ouvrir le DUT',
        'issued' => ['title' => 'DUT émis', 'body' => 'Le DUT :reference est émis. Le document est disponible dans votre espace dès qu’il est prêt.'],
        'cancelled' => ['title' => 'DUT annulé', 'body' => 'L’OIC a annulé le DUT :reference. Il n’est plus valable sur la route.'],
    ],

    'shipper_card' => [
        'open' => 'Voir ma carte',
        'renew' => 'Renouveler ma carte',
        'open_admin' => 'Ouvrir l’administration',
        'issued' => ['title' => 'Carte du chargeur émise', 'body' => 'Votre carte du chargeur :number est émise. Elle est valable jusqu’au :date.'],
        'renewed' => ['title' => 'Carte du chargeur renouvelée', 'body' => 'Votre carte du chargeur :number est renouvelée jusqu’au :date.'],
        'suspended' => ['title' => 'Carte du chargeur suspendue', 'body' => 'L’OIC a suspendu votre carte du chargeur :number.'],
        'reactivated' => ['title' => 'Carte du chargeur réactivée', 'body' => 'L’OIC a levé la suspension de votre carte du chargeur :number.'],
        'expired' => ['title' => 'Carte du chargeur expirée', 'body' => 'Votre carte du chargeur :number a expiré le :date. Demandez son renouvellement depuis votre espace.'],
        'refused' => ['title' => 'Demande de carte refusée', 'body' => 'L’OIC a refusé votre demande de carte du chargeur. Vous pouvez faire une nouvelle demande depuis votre espace.'],
        'renewal_closed' => ['title' => 'Demande de renouvellement close', 'body' => 'L’OIC a clos votre demande de renouvellement de la carte du chargeur :number.'],
        'renewal_closed_by_suspension' => 'Votre demande de renouvellement en cours est close.',
        'reminder' => [
            'title' => 'Carte du chargeur à renouveler',
            'body' => '{0} Votre carte du chargeur :number expire aujourd’hui. Demandez son renouvellement.|{1} Votre carte du chargeur :number expire demain (:date). Demandez son renouvellement.|[2,*] Votre carte du chargeur :number expire dans :count jours (:date). Demandez son renouvellement.',
        ],
        'to_review' => ['title' => 'Carte du chargeur à émettre', 'body' => 'La structure :name attend l’émission de sa carte du chargeur.'],
        'renewal_to_review' => ['title' => 'Carte du chargeur à renouveler', 'body' => 'La structure :name attend le renouvellement de sa carte du chargeur.'],
    ],

    'convoy' => [
        'open' => 'Suivre le convoi',
        'departed' => ['title' => 'Convoi parti', 'body' => 'Le convoi :reference est en route.'],
        'checkpoint_passed' => ['title' => 'Point de passage franchi', 'body' => 'Le convoi :reference a franchi le point de passage :checkpoint.'],
        'long_stop' => ['title' => 'Arrêt prolongé', 'body' => 'Un véhicule du convoi :reference est à l’arrêt depuis :minutes min.'],
        'long_stop_at' => ['title' => 'Arrêt prolongé', 'body' => 'Un véhicule du convoi :reference est à l’arrêt depuis :minutes min (:checkpoint).'],
        'geofence_exit' => ['title' => 'Sortie de corridor', 'body' => 'Un véhicule du convoi :reference est sorti du corridor prévu.'],
        'arrived' => ['title' => 'Convoi arrivé', 'body' => 'Le convoi :reference est arrivé à destination.'],
    ],

    'field' => [
        'open' => 'Voir ma demande',
        'open_admin' => 'Ouvrir l’administration',
        'amount' => 'Montant à régler : :amount.',
        'confirmed' => ['title' => 'Demande confirmée', 'body' => 'L’OIC a confirmé votre demande :reference (:service).'],
        'rejected' => ['title' => 'Demande refusée', 'body' => 'L’OIC a refusé votre demande :reference (:service).'],
        'to_review' => ['title' => 'Demande de terrain à étudier', 'body' => 'La demande :reference (:service) attend sa prise en charge.'],
    ],

    'freight' => [
        'open' => 'Ouvrir la Bourse de Fret',
        'proposal_received' => ['title' => 'Nouvelle proposition', 'body' => 'Un transporteur a fait une proposition sur votre offre :reference.'],
        'proposal_accepted' => ['title' => 'Proposition acceptée', 'body' => 'Votre proposition sur l’offre :reference a été acceptée.'],
        'proposal_rejected' => ['title' => 'Proposition non retenue', 'body' => 'Votre proposition sur l’offre :reference n’a pas été retenue.'],
        'offer_expired' => ['title' => 'Offre expirée', 'body' => 'Votre offre :reference a atteint sa date de clôture sans être attribuée.'],
        'offer_moderated' => ['title' => 'Offre retirée', 'body' => 'L’OIC a retiré votre offre :reference de la Bourse de Fret.'],
        'capacity_moderated' => ['title' => 'Annonce retirée', 'body' => 'L’OIC a retiré votre annonce de camions disponibles (:route) de la Bourse de Fret.'],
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

    'seminar' => [
        'open' => 'Voir mes inscriptions',
        'registered' => ['title' => 'Inscription enregistrée', 'body' => 'L’inscription :reference à « :title » (:city, :date) est enregistrée. L’OIC la confirmera.', 'participant' => 'Vous êtes inscrit à « :title » (:city, :date). L’OIC confirmera votre inscription.'],
        'confirmed' => ['title' => 'Inscription confirmée', 'body' => 'L’inscription :reference à « :title » (:city, :date) est confirmée.', 'participant' => 'Votre inscription à « :title » (:city, :date) est confirmée.'],
        'cancelled' => ['title' => 'Inscription annulée', 'body' => 'L’inscription :reference à « :title » est annulée.', 'participant' => 'Votre inscription à « :title » (:date) est annulée.'],
        'refused' => ['title' => 'Inscription refusée', 'body' => 'L’OIC n’a pas retenu l’inscription :reference à « :title ».', 'participant' => 'L’OIC n’a pas retenu votre inscription à « :title » (:date).'],
        'session_cancelled' => ['title' => 'Session annulée', 'body' => 'La session « :title » du :date est annulée par l’OIC. L’inscription :reference est annulée.', 'participant' => 'La session « :title » du :date est annulée par l’OIC.'],
        'reminder' => ['title' => 'Rappel : votre formation approche', 'body' => 'La session « :title » commence le :date (:city). Inscription :reference.', 'participant' => 'Rappel : la session « :title » commence le :date (:city).'],
        'certificate_ready' => ['title' => 'Attestation disponible', 'body' => 'L’attestation de participation à « :title » (inscription :reference) est disponible dans votre espace.', 'participant' => 'Votre attestation de participation à « :title » est disponible : demandez-la à la structure qui vous a inscrit.'],
    ],

    'ticket' => [
        'open' => 'Voir le ticket',
        'open_admin' => 'Ouvrir l’administration',
        'follow' => 'Suivre mon ticket',
        'link_validity' => 'Ce lien personnel est valable :days jours. Ne le transmettez pas.',
        'answer_intro' => 'Réponse de l’assistance :',
        'opened' => ['title' => 'Ticket :reference reçu', 'body' => 'Votre demande « :subject » est enregistrée sous la référence :reference. L’assistance de l’OIC vous répondra.'],
        'answered' => ['title' => 'Réponse à votre ticket :reference', 'body' => 'L’assistance de l’OIC a répondu à votre demande « :subject ».'],
        'in_progress' => ['title' => 'Ticket :reference pris en charge', 'body' => 'Votre demande « :subject » est prise en charge par l’assistance de l’OIC.'],
        'resolved' => ['title' => 'Ticket :reference résolu', 'body' => 'L’assistance de l’OIC considère votre demande « :subject » comme résolue. Répondez si ce n’est pas le cas : le ticket sera rouvert.'],
        'auto_closed' => ['title' => 'Ticket :reference clôturé', 'body' => 'Sans réponse de votre part, le ticket « :subject » est clôturé. Ouvrez un nouveau ticket au besoin.'],
        'staff_opened' => ['title' => 'Nouveau ticket :reference', 'body' => 'Un ticket « :subject » vient d’être ouvert.'],
        'staff_replied' => ['title' => 'Réponse du demandeur, ticket :reference', 'body' => 'Le demandeur a répondu sur le ticket « :subject ».'],
        'staff_assigned' => ['title' => 'Ticket :reference confié', 'body' => 'Le ticket « :subject » vous est confié.'],
    ],

    'payment_refund' => [
        'title' => 'Paiement remboursé',
        'body' => 'L’OIC a enregistré le remboursement de :amount pour le dossier :reference.',
        'transfer' => 'Référence du virement : :transfer',
    ],
];
