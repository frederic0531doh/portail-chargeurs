<?php

return [
    'http' => [
        400 => 'The request is invalid.',
        401 => 'Authentication required.',
        403 => 'You do not have access to this resource.',
        404 => 'Resource not found.',
        405 => 'Method not allowed.',
        413 => 'The uploaded file is too large.',
        422 => 'The submitted data is invalid.',
        429 => 'Too many requests. Try again in a moment.',
        500 => 'Something went wrong. Try again later.',
        503 => 'The service is under maintenance.',
    ],
    'maintenance' => 'The service is under maintenance.',
    'update_required' => 'Update the app to continue.',
    'idempotency_required' => 'The Idempotency-Key header (UUID) is required.',
    'idempotency_reused' => 'This Idempotency-Key has already been used for a different request.',
    'idempotency_in_progress' => 'An identical request is already in progress.',
];
