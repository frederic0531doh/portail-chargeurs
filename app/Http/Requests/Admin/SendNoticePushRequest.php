<?php

namespace App\Http\Requests\Admin;

use App\Actions\Notice\SendNoticePush;
use Illuminate\Foundation\Http\FormRequest;

/** Ciblage de l'envoi push d'un avis : règles du domaine (SendNoticePush). L'état de l'avis est contrôlé par l'action. */
class SendNoticePushRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return SendNoticePush::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['target' => 'destinataires', 'profile' => 'profil', 'organization' => 'structure'];
    }
}
