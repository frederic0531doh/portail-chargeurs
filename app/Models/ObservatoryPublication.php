<?php

namespace App\Models;

use App\Enums\PublicationKind;
use App\Enums\StaffRole;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Publication de l'Observatoire (bulletin, étude, rapport) en PDF, sur le disque privé. Écriture :
 * App\Actions\Observatory. `is_public` : visible des visiteurs ; sinon réservée aux chargeurs connectés.
 */
#[Fillable(['kind', 'title_fr', 'title_en', 'summary_fr', 'summary_en', 'published_at', 'is_public'])]
class ObservatoryPublication extends Model
{
    use HasFactory, HasTranslations, HasUuid, LogsActivity, SoftDeletes;

    public const DISK = 'private';

    public const FOLDER = 'observatory';

    protected function casts(): array
    {
        return [
            'kind' => PublicationKind::class,
            'published_at' => 'datetime',
            'is_published' => 'boolean',
            'is_public' => 'boolean',
            'size' => 'integer',
        ];
    }

    /**
     * Lecteur des publications réservées : chargeur actif, e-mail vérifié, membre d'au moins une structure (quel que
     * soit son statut) ; agents `editor` et `super_admin`.
     */
    public static function isReader(?User $user): bool
    {
        if ($user === null || ! $user->is_active) {
            return false;
        }

        return $user->isShipper()
            ? $user->hasVerifiedEmail() && $user->organizations->isNotEmpty()
            : $user->hasStaffRole(StaffRole::Editor);
    }

    /**
     * Publications lisibles par `$user` (null : visiteur) : publiées, parues, non retirées, publiques ou réservées.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        $query->where('is_published', true)->whereNotNull('published_at')->where('published_at', '<=', now())
            ->when(! self::isReader($user), fn (Builder $query) => $query->where('is_public', true));
    }

    public function isVisibleTo(?User $user): bool
    {
        return $this->is_published && ! $this->trashed() && $this->published_at !== null && $this->published_at->lte(now())
            && ($this->is_public || self::isReader($user));
    }

    public function hasFile(): bool
    {
        return filled($this->path) && Storage::disk(self::DISK)->exists($this->path);
    }

    /** Nom proposé au téléchargement : titre dans la langue courante. */
    public function downloadName(): string
    {
        return (Str::slug((string) $this->t('title')) ?: 'publication').'.pdf';
    }

    /** Envoi du fichier, toujours en pièce jointe. L'appelant a vérifié le droit de le lire (policy `view`). */
    public function download(): StreamedResponse
    {
        abort_unless($this->hasFile(), 404);

        return Storage::disk(self::DISK)->download($this->path, $this->downloadName(), [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $this->is_public ? 'no-cache, private' : 'private, no-store',
        ]);
    }
}
