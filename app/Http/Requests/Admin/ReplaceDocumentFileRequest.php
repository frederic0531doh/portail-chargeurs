<?php

namespace App\Http\Requests\Admin;

use App\Actions\Document\ReplaceDocumentFile;
use App\Http\Requests\Admin\Concerns\ExplainsDocumentUpload;
use Illuminate\Foundation\Http\FormRequest;

/** Nouveau fichier d'un document : règles du domaine (ReplaceDocumentFile::fileRules()). */
class ReplaceDocumentFileRequest extends FormRequest
{
    use ExplainsDocumentUpload;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ReplaceDocumentFile::fileRules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['file' => 'fichier'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->fileMessages();
    }
}
