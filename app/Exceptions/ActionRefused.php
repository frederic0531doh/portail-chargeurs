<?php

namespace App\Exceptions;

/** Action impossible dans l'état actuel du dossier : erreur codée dans l'API, flash `error` et retour sur le web. */
class ActionRefused extends PortailException
{
    /**
     * `ActionRefused::because('bsc.not_editable')` : message `domain.bsc_not_editable`.
     *
     * @param  array<string, string|int>  $replace
     */
    public static function because(string $code, array $replace = [], int $status = 409, ?int $retryAfter = null): self
    {
        return new self($status, $code, __('domain.'.str_replace('.', '_', $code), $replace), $retryAfter ? ['Retry-After' => $retryAfter] : []);
    }
}
