<?php

namespace App\Rules;

use Closure;
use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/** Publication de l'Observatoire : PDF d'après le contenu du fichier (en-tête `%PDF-`), extension `.pdf`. */
class PdfDocument implements ValidationRule
{
    /** Type réel => extensions admises, la première servant à l'enregistrement (App\Support\Files\PrivateUpload). */
    public const TYPES = ['application/pdf' => ['pdf']];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = $value instanceof UploadedFile && $value->isValid() ? self::typeOf($value) : null;

        if ($type === null || strtolower($value->getClientOriginalExtension()) !== 'pdf') {
            $fail('domain.observatory_file_type')->translate();
        }
    }

    /** Type réel admis, ou null. */
    public static function typeOf(UploadedFile $file): ?string
    {
        $path = $file->getPathname();

        return str_starts_with((string) file_get_contents($path, length: 5), '%PDF-')
            && (new finfo(FILEINFO_MIME_TYPE))->file($path) === 'application/pdf'
            ? 'application/pdf'
            : null;
    }
}
