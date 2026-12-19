<?php

// Messages métier communs au web, à l'API et à l'administration.
return [
    'invalid_transition' => 'Action impossible : le dossier est au statut « :from » et ne peut pas passer à « :to ».',
    'invalid_code' => 'Ce code n’est pas valide ou a expiré.',
    'too_many_codes' => 'Trop de codes demandés. Réessayez dans une heure.',
    'shipper_only' => 'Cet espace est réservé aux chargeurs.',
    'staff_only' => 'Cet espace est réservé aux agents de l’OIC.',
    'staff_two_factor_needed' => 'Activez votre double authentification pour réinitialiser les accès d’un agent.',
    'staff_two_factor_absent' => 'Cet agent n’a pas de double authentification à retirer.',
    'staff_account_only' => 'Cette action ne concerne que les agents de l’OIC.',
    'staff_own_account' => 'Vous ne pouvez pas réinitialiser vos propres accès : demandez à un autre super administrateur.',
    'organization_required' => 'Votre compte n’est rattaché à aucune structure. Contactez l’OIC.',
    'account_disabled' => 'Ce compte est désactivé. Contactez l’OIC.',
    'email_unverified' => 'Vérifiez votre adresse e-mail pour continuer.',
    'registration_closed' => 'Les inscriptions ne sont pas encore ouvertes. Si vous avez déjà un compte, connectez-vous.',
    'two_factor_required' => 'Ce compte utilise la double authentification : connectez-vous sur le portail web.',
    'password_reset_sent' => 'Si un compte correspond à cette adresse, un code vient d’être envoyé par e-mail.',
    'password_reset_done' => 'Votre mot de passe a été réinitialisé. Connectez-vous.',
    'verification_sent' => 'Un nouveau code de vérification vient d’être envoyé.',
    'email_already_verified' => 'Votre adresse e-mail est déjà vérifiée : elle ne peut plus être corrigée ici.',
    'email_unchanged' => 'C’est déjà l’adresse de votre compte. Demandez plutôt un nouveau message.',
    'too_many_email_changes' => 'Trop de corrections d’adresse. Réessayez plus tard.',
    'email_corrected' => 'Votre adresse e-mail est corrigée. Un nouveau message de vérification vient d’y être envoyé.',
];
