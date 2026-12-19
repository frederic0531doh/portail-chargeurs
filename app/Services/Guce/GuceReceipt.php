<?php

namespace App\Services\Guce;

/** Réponse du GUCE. `reference` : jamais inventée ; null si le GUCE n'en donne pas ou si l'envoi est simulé. */
final readonly class GuceReceipt
{
    public function __construct(public ?string $reference, public bool $simulated = false) {}
}
