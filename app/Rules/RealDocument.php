<?php

namespace App\Rules;

use Closure;
use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/** PDF, JPG ou PNG d'après le contenu du fichier, jamais d'après le type annoncé ; l'extension doit correspondre. */
class RealDocument implements ValidationRule
{
    /** Type réel => extensions admises, la première servant à l'enregistrement. */
    public const TYPES = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = $value instanceof UploadedFile && $value->isValid() ? self::typeOf($value) : null;

        if ($type === null || ! in_array(strtolower($value->getClientOriginalExtension()), self::TYPES[$type], true)) {
            $fail('domain.file_type')->translate();
        }
    }

    /** Type réel admis, ou null. */
    public static function typeOf(UploadedFile $file): ?string
    {
        $path = $file->getPathname();
        $type = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';

        return match (true) {
            ! isset(self::TYPES[$type]) => null,
            $type === 'application/pdf' => str_starts_with((string) file_get_contents($path, length: 5), '%PDF-') ? $type : null,
            default => @getimagesize($path) !== false ? $type : null,
        };
    }
}
