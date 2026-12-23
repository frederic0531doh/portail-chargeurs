<?php

namespace App\Http\Requests\Admin;

use App\Actions\Notice\SendNotificationBroadcast;
use Illuminate\Foundation\Http\FormRequest;

/** Envoi ciblé de l'OIC : règles du domaine (SendNotificationBroadcast). Droits et destinataires : l'action. */
class SendBroadcastRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return SendNotificationBroadcast::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'title_fr' => 'titre (français)', 'title_en' => 'titre (anglais)', 'body_fr' => 'texte (français)', 'body_en' => 'texte (anglais)',
            'channels' => 'canaux', 'channels.*' => 'canal', 'target' => 'destinataires', 'profile' => 'profil', 'organization' => 'structure',
        ];
    }
}
