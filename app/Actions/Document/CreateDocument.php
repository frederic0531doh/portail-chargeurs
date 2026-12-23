<?php

namespace App\Actions\Document;

use App\Actions\Document\Concerns\LinksDocumentService;
use App\Actions\Document\Concerns\ValidatesDocument;
use App\Models\Document;
use App\Models\User;
use App\Rules\PublicDocumentFile;
use App\Support\Files\PrivateUpload;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Dépose un document à télécharger, toujours non publié : la publication a son action (PublishDocument). Fichier sur
 * le disque privé, servi au public par la route `documents.download` une fois publié.
 */
class CreateDocument
{
    use LinksDocumentService, ValidatesDocument;

    /** @param  array<string, mixed>  $data  champs de rules(), dont `file` (UploadedFile) ; les autres sont ignorés */
    public function handle(User $by, array $data): Document
    {
        Gate::forUser($by)->authorize('create', Document::class);
        $data = $this->validated($data, partial: false);
        $file = $data['file'];

        return PrivateUpload::transaction($file, Document::FOLDER, function (Closure $store) use ($by, $data) {
            $document = (new Document)->fill(Arr::except($data, 'file'))->forceFill([
                ...$store(),
                'disk' => Document::DISK,
                'is_published' => false,
            ]);
            $document->save();
            $serviceId = $document->service_id === null ? null : (int) $document->service_id;

            $document->logActivity('document.created', [
                'kind' => $document->kind->value,
                'mime_type' => $document->mime_type,
                'size' => $document->size,
                'service' => $this->serviceSlug($serviceId),
            ], $by);
            $this->logServiceChange($document, null, $serviceId, $by);

            return $document->refresh();
        }, PublicDocumentFile::class);
    }
}
