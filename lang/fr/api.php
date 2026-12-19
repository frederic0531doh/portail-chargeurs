<?php

return [
    'http' => [
        400 => 'La requête n’est pas valide.',
        401 => 'Connexion requise.',
        403 => 'Vous n’avez pas accès à cette ressource.',
        404 => 'Ressource introuvable.',
        405 => 'Méthode non autorisée.',
        413 => 'Le fichier envoyé est trop volumineux.',
        422 => 'Les données envoyées ne sont pas valides.',
        429 => 'Trop de requêtes. Réessayez dans un instant.',
        500 => 'Une erreur est survenue. Réessayez plus tard.',
        503 => 'Le service est en maintenance.',
    ],
    'maintenance' => 'Le service est en maintenance.',
    'update_required' => 'Mettez l’application à jour pour continuer.',
    'idempotency_required' => 'L’en-tête Idempotency-Key (UUID) est obligatoire.',
    'idempotency_reused' => 'Cette clé Idempotency-Key a déjà servi pour une autre requête.',
    'idempotency_in_progress' => 'Une requête identique est déjà en cours.',
];
