<?php

namespace App\Http\Requests\Portail\Bsc;

use App\Actions\Bsc\AddBscDocument;
use App\Http\Controllers\Portail\Support\UploadLimit;
use Illuminate\Foundation\Http\FormRequest;

/** Pièce jointe. « Continuer » sans fichier choisi passe seulement à l'étape suivante. */
class StoreBscDocumentRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->continues() && ! $this->hasAttachment() ? [] : AddBscDocument::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $tooLarge = __('portail.bsc.errors.file_too_large', ['limit' => UploadLimit::label()]);

        // `uploaded` : fichier refusé par PHP avant d'arriver à l'application.
        return ['file.required' => __('portail.bsc.errors.file_required'), 'file.max' => $tooLarge, 'file.uploaded' => $tooLarge];
    }

    /** Vrai aussi pour un fichier refusé par PHP, que hasFile() ignore. */
    public function hasAttachment(): bool
    {
        return $this->files->get('file') !== null;
    }

    public function continues(): bool
    {
        return $this->input('suite') === SaveBscStepRequest::NEXT;
    }
}
