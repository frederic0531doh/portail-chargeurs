<?php

namespace App\Services\Push;

/** Envoi des notifications push. L'implémentation FCM est reportée : FakePushSender seulement. */
interface PushSender
{
    /**
     * @param  list<string>  $tokens
     * @return list<string> jetons refusés par le service, à supprimer de `devices`
     */
    public function send(array $tokens, PushMessage $message): array;
}
