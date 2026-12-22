<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** Destinataires de l'envoi push d'un avis (App\Actions\Notice\SendNoticePush). */
enum NoticePushTarget: string
{
    use HasLabel;

    case All = 'all';
    case Profile = 'profile';
    case Organization = 'organization';
}
