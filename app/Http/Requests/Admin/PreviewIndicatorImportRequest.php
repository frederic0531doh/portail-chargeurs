<?php

namespace App\Http\Requests\Admin;

use App\Actions\Observatory\PreviewIndicatorImport;
use App\Support\Admin\UploadLimit;
use Illuminate\Foundation\Http\FormRequest;

/** Fichier CSV d'indicateurs à analyser : règles du domaine (PreviewIndicatorImport::rules()). */
class PreviewIndicatorImportRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return PreviewIndicatorImport::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['file' => 'fichier'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => 'Choisissez le fichier CSV à analyser.',
            'file.uploaded' => UploadLimit::uploadFailedMessage($this->file('file')),
            'file.max' => 'Le fichier ne doit pas dépasser '.UploadLimit::label((int) config('portail.observatory.import_max_kb') * 1024).'.',
            'file.extensions' => 'Le fichier doit être au format CSV (extension .csv ou .txt).',
        ];
    }
}
