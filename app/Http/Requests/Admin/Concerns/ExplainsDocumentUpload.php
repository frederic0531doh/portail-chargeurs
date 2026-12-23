<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Support\Admin\UploadLimit;

/** Messages du champ `file` d'un document : taille du module en Mo, et cause d'un fichier refusé par PHP. */
trait ExplainsDocumentUpload
{
    /** @return array<string, string> */
    protected function fileMessages(): array
    {
        return [
            'file.uploaded' => UploadLimit::uploadFailedMessage($this->file('file')),
            'file.max' => 'Le fichier ne doit pas dépasser '.UploadLimit::label((int) config('portail.documents.max_kb') * 1024).'.',
            'file.required' => 'Choisissez le fichier à déposer.',
        ];
    }
}
