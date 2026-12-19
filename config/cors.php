<?php

/*
| L'application mobile native n'a pas besoin de CORS. Seuls les domaines déclarés sont admis
| (CORS_ALLOWED_ORIGINS, séparés par des virgules) ; aucun par défaut.
*/

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Retry-After', 'Idempotency-Replayed'],
    'max_age' => 0,
    'supports_credentials' => false,
];
