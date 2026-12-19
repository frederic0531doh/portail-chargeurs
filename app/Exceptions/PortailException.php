<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Erreur métier : statut HTTP, message traduit et `code` lisible renvoyé par l'API. */
class PortailException extends HttpException
{
    /** @param  array<string, string|int>  $headers */
    public function __construct(
        int $status,
        public readonly string $errorCode,
        string $message,
        array $headers = [],
        /** @var array<string, mixed> données ajoutées au corps de la réponse de l'API */
        public readonly array $extra = [],
    ) {
        parent::__construct($status, $message, null, $headers);
    }
}
