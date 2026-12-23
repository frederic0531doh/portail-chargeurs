<?php

namespace App\Http\Requests\Admin;

use App\Actions\Observatory\ReplacePublicationFile;
use App\Http\Requests\Admin\Concerns\ExplainsDocumentUpload;
use Illuminate\Foundation\Http\FormRequest;

/** Nouveau PDF d'une publication de l'Observatoire : règles du domaine (ReplacePublicationFile::fileRules()). */
class ReplacePublicationFileRequest extends FormRequest
{
    use ExplainsDocumentUpload;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ReplacePublicationFile::fileRules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['file' => 'fichier'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->fileMessages((int) config('portail.observatory.max_kb'));
    }
}
