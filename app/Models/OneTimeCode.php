<?php

namespace App\Models;

use App\Enums\CodePurpose;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Code à 6 chiffres envoyé par e-mail (application mobile). Seule son empreinte est conservée. */
#[Fillable(['user_id', 'purpose', 'code_hash', 'attempts', 'expires_at'])]
#[Hidden(['code_hash'])]
class OneTimeCode extends Model
{
    use MassPrunable;

    protected function casts(): array
    {
        return [
            'purpose' => CodePurpose::class,
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<', now());
    }
}
