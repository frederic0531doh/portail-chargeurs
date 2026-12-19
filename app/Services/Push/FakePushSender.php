<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Log;

/** N'envoie rien. Garde les messages en mémoire pour les tests ; ne journalise ni jeton ni contenu. */
class FakePushSender implements PushSender
{
    /** @var list<array{tokens: list<string>, message: PushMessage}> */
    public array $sent = [];

    /** @var list<string> jetons à déclarer refusés (tests) */
    public array $rejected = [];

    public function send(array $tokens, PushMessage $message): array
    {
        $this->sent[] = compact('tokens', 'message');
        Log::debug('Push simulé', ['devices' => count($tokens), 'type' => $message->data['type'] ?? null]);

        return array_values(array_intersect($tokens, $this->rejected));
    }
}
