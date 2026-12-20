<?php

namespace App\Models;

use App\Enums\ApiClientKind;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Client machine : télématique GPS ou partenaire. Seule l’empreinte du jeton est conservée. */
#[Fillable(['name', 'kind', 'abilities'])]
#[Hidden(['token_hash'])]
class ApiClient extends Model
{
    use HasFactory, LogsActivity;

    protected function casts(): array
    {
        return [
            'kind' => ApiClientKind::class,
            'abilities' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Client actif du type voulu, désigné par son jeton en clair. */
    public static function findActive(?string $token, ApiClientKind $kind): ?self
    {
        if ($token === null || $token === '') {
            return null;
        }

        return self::query()->where('token_hash', self::hashToken($token))->where('kind', $kind)->where('is_active', true)->first();
    }
}
