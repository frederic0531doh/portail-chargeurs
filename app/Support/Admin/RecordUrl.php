<?php

namespace App\Support\Admin;

use App\Models\BscRequest;
use Illuminate\Database\Eloquent\Model;

/** Fiche d'un dossier dans l'administration, ou null tant que son module n'est pas livré. */
final class RecordUrl
{
    public static function for(Model $record): ?string
    {
        return $record instanceof BscRequest ? route('admin.bsc.show', $record) : null;
    }
}
