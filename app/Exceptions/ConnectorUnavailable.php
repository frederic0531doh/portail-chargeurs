<?php

namespace App\Exceptions;

/** Service externe absent ou en panne (paiement, GUCE). Un connecteur factice est toujours refusé en production. */
class ConnectorUnavailable extends ActionRefused
{
    public static function for(string $connector): self
    {
        return new self(503, $connector.'.unavailable', __('domain.'.$connector.'_unavailable'));
    }

    /** À appeler dans le constructeur de chaque connecteur factice. */
    public static function ifProduction(string $connector): void
    {
        if (app()->isProduction()) {
            throw self::for($connector);
        }
    }
}
