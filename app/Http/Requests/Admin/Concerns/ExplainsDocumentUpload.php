<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Support\Admin\UploadLimit;

/** Messages du champ `file` d'un document : taille du module en Mo, et cause d'un fichier refusé par PHP. */
trait ExplainsDocumentUpload
{
    /**
     * @param  int|null  $maxKilobytes  taille du module (`portail.documents.max_kb` par défaut)
     * @return array<string, string>
     */
    protected function fileMessages(?int $maxKilobytes = null): array
    {
        $maxKilobytes ??= (int) config('portail.documents.max_kb');

        return [
            'file.uploaded' => UploadLimit::uploadFailedMessage($this->file('file')),
            'file.max' => 'Le fichier ne doit pas dépasser '.UploadLimit::label($maxKilobytes * 1024).'.',
            'file.required' => 'Choisissez le fichier à déposer.',
        ];
    }
}
