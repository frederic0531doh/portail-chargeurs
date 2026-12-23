<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** Canaux d'un envoi ciblé de l'OIC (App\Actions\Notice\SendNotificationBroadcast). `push` : centre de notifications et push FCM. */
enum BroadcastChannel: string
{
    use HasLabel;

    case Push = 'push';
    case Mail = 'mail';
}
