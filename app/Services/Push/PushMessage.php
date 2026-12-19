<?php

namespace App\Services\Push;

/** `data` : `type` et `uuid` de l'objet à ouvrir, jamais de donnée personnelle (docs/portail/api.md). */
final readonly class PushMessage
{
    /** @param  array<string, string>  $data */
    public function __construct(public string $title, public string $body, public array $data = []) {}
}
