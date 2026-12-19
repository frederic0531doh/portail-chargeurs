<?php

namespace App\Models;

use App\Enums\ApiClientKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Client machine : télématique GPS ou partenaire. Seule l’empreinte du jeton est conservée. */
#[Fillable(['name', 'kind', 'abilities'])]
#[Hidden(['token_hash'])]
class ApiClient extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => ApiClientKind::class,
            'abilities' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
