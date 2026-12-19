<?php

namespace App\Models;

use App\Enums\OrganizationDocumentKind;
use App\Enums\ReviewStatus;
use App\Models\Concerns\HasStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pièce de vérification d’une structure (disque « private »). */
#[Fillable(['kind', 'path', 'original_name'])]
class OrganizationDocument extends Model
{
    use HasFactory, HasStatus, HasUuid;

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'kind' => OrganizationDocumentKind::class,
            'status' => ReviewStatus::class,
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
