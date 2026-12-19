<?php

namespace App\Support\Files;

use Illuminate\Support\Str;

/** Nom d'origine d'un fichier envoyé, assaini : affiché et proposé au téléchargement, jamais utilisé comme chemin. */
final class FileName
{
    private const MAX_LENGTH = 100;

    /** Lettres, chiffres, espace, point, tiret, parenthèses et souligné ; extension imposée par le type réel. */
    public static function clean(string $original, string $extension): string
    {
        $name = Str::afterLast(str_replace('\\', '/', mb_scrub($original)), '/');
        $name = pathinfo($name, PATHINFO_FILENAME) ?: $name;
        $name = preg_replace('/[^\p{L}\p{M}\p{N} ._()’-]+/u', ' ', $name);
        $name = Str::limit(trim(Str::squish($name), ' .'), self::MAX_LENGTH, '');

        return ($name === '' ? 'document' : $name).'.'.$extension;
    }
}
