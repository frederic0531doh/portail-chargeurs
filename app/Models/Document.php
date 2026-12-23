<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Document public à télécharger (procédure, guide, formulaire, texte réglementaire). Écriture : App\Actions\Document.
 * Fichier sur le disque `private` (`disk`), servi par la route `documents.download` ; `disk = public` pour un fichier
 * déposé avant le module Documents. `path` null : fichier [à fournir].
 */
#[Fillable(['service_id', 'title_fr', 'title_en', 'kind', 'path', 'size', 'is_published'])]
class Document extends Model
{
    use HasFactory, HasTranslations, HasUuid, LogsActivity, SoftDeletes;

    /** Disque des fichiers déposés par le module Documents. */
    public const DISK = 'private';

    /** Dossier des fichiers sur le disque. */
    public const FOLDER = 'documents';

    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'is_published' => 'boolean',
            'size' => 'integer',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** Disque du fichier ; une ligne antérieure au module sans `disk` est lue sur le disque `public`. */
    public function fileDisk(): string
    {
        return $this->disk ?: 'public';
    }

    /** Le fichier existe sur son disque. */
    public function hasFile(): bool
    {
        return filled($this->path) && Storage::disk($this->fileDisk())->exists($this->path);
    }

    /** Proposé au public : publié, non retiré, fichier présent. */
    public function isDownloadable(): bool
    {
        return $this->is_published && ! $this->trashed() && $this->hasFile();
    }

    /** Adresse publique de téléchargement (route `documents.download`), ou null sans fichier. */
    public function url(): ?string
    {
        return filled($this->path) ? route('documents.download', $this) : null;
    }

    /** Nom proposé au téléchargement : titre dans la langue courante, extension du fichier enregistré. */
    public function downloadName(): string
    {
        $extension = strtolower(pathinfo((string) $this->path, PATHINFO_EXTENSION));

        return rtrim((Str::slug((string) $this->t('title')) ?: 'document').'.'.$extension, '.');
    }

    /** Envoi du fichier, toujours en pièce jointe. L'appelant a vérifié le droit de le lire (isDownloadable(), policy). */
    public function download(): StreamedResponse
    {
        abort_unless($this->hasFile(), 404);

        return Storage::disk($this->fileDisk())->download($this->path, $this->downloadName(), array_filter([
            'Content-Type' => $this->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-cache, private',
        ]));
    }
}
