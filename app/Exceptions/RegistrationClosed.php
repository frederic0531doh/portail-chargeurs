<?php

namespace App\Exceptions;

/** Inscriptions fermées : 403 dans l'API, retour à la page d'inscription avec le flash `error` sur le web. */
class RegistrationClosed extends PortailException
{
    public function __construct()
    {
        parent::__construct(403, 'auth.registration_closed', __('domain.registration_closed'));
    }
}
