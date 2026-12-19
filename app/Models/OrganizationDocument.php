<?php

namespace App\Models;

use App\Enums\OrganizationDocumentKind;
use App\Enums\ReviewStatus;
use App\Enums\VerificationStatus;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Pièce de vérification d’une structure (disque « private »). */
#[Fillable(['kind', 'path', 'original_name'])]
class OrganizationDocument extends Model
{
    use HasFactory, HasStatus, HasUuid, SoftDeletes;

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'kind' => OrganizationDocumentKind::class,
            'status' => ReviewStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Contrôlable pendant la vérification de la structure ; ensuite, seulement une pièce ajoutée et pas encore vue. */
    public function isReviewable(): bool
    {
        return match ($this->organization->verification_status) {
            VerificationStatus::Pending => true,
            VerificationStatus::Verified => $this->status === ReviewStatus::Pending,
            default => false,
        };
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
