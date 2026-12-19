<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BscDocument;
use App\Models\OrganizationDocument;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pièce d'un chargeur : lien signé temporaire (App\Support\Admin\Attachment) et policy `view` du dossier. */
class AttachmentController extends Controller
{
    /** Alias polymorphe => modèle de la pièce et relation vers le dossier qui porte la policy. */
    public const TYPES = [
        'organization_document' => [OrganizationDocument::class, 'organization'],
        'bsc_document' => [BscDocument::class, 'bscRequest'],
    ];

    /** Seuls ces formats s'affichent dans la page ; tout autre contenu est téléchargé. */
    private const INLINE = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    public function show(string $type, string $uuid): StreamedResponse
    {
        [$model, $relation] = self::TYPES[$type];
        $document = $model::query()->with($relation)->where('uuid', $uuid)->firstOrFail();
        abort_if($document->{$relation} === null, 404);
        Gate::authorize('view', $document->{$relation});

        $disk = Storage::disk('private');
        abort_unless($disk->exists($document->path), 404);

        $mime = $disk->mimeType($document->path) ?: 'application/octet-stream';
        $inline = in_array($mime, self::INLINE, true);

        return $disk->response($document->path, $document->original_name ?? basename($document->path), [
            'Content-Type' => $inline ? $mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $inline ? 'inline' : 'attachment');
    }
}
