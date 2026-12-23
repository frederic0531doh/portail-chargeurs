<?php

namespace App\Rules;

use Closure;
use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Document à télécharger (module Documents) : PDF, Word ou Excel d'après le contenu du fichier, jamais d'après le type
 * annoncé ; l'extension doit correspondre. Un fichier Office avec macros est refusé.
 */
class PublicDocumentFile implements ValidationRule
{
    /** Type réel => extensions admises, la première servant à l'enregistrement. */
    public const TYPES = [
        'application/pdf' => ['pdf'],
        'application/msword' => ['doc'],
        'application/vnd.ms-excel' => ['xls'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
    ];

    /** Signature d'un conteneur OLE2 (Word 97-2003, Excel 97-2003). */
    private const OLE_SIGNATURE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    /** Types que `finfo` donne à un conteneur OLE2 sans en préciser l'application. */
    private const OLE_GENERIC = ['application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = $value instanceof UploadedFile && $value->isValid() ? self::typeOf($value) : null;

        if ($type === null || ! in_array(strtolower($value->getClientOriginalExtension()), self::TYPES[$type], true)) {
            $fail('domain.document_file_type')->translate();
        }
    }

    /** Type réel admis, ou null. */
    public static function typeOf(UploadedFile $file): ?string
    {
        $path = $file->getPathname();
        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        $head = (string) file_get_contents($path, length: 8);

        return match (true) {
            str_starts_with($head, '%PDF-') => $detected === 'application/pdf' ? $detected : null,
            $head === self::OLE_SIGNATURE => self::oleType($detected, strtolower($file->getClientOriginalExtension())),
            str_starts_with($head, "PK\x03\x04") => self::openXmlType($path),
            default => null,
        };
    }

    /** Word ou Excel 97-2003 : type précisé par `finfo`, sinon déduit de l'extension (le conteneur est contrôlé). */
    private static function oleType(string $detected, string $extension): ?string
    {
        if (in_array($detected, ['application/msword', 'application/vnd.ms-excel'], true)) {
            return $detected;
        }

        if (! in_array($detected, self::OLE_GENERIC, true)) {
            return null; // autre conteneur OLE2 reconnu (installateur, Outlook…)
        }

        return match ($extension) {
            'doc' => 'application/msword',
            'xls' => 'application/vnd.ms-excel',
            default => null,
        };
    }

    /** Word ou Excel 2007+ : contenu de l'archive, sans macro. */
    private static function openXmlType(string $path): ?string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            if ($zip->locateName('[Content_Types].xml') === false) {
                return null;
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (strcasecmp(basename((string) $zip->getNameIndex($i)), 'vbaProject.bin') === 0) {
                    return null;
                }
            }

            return match (true) {
                $zip->locateName('word/document.xml') !== false => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                $zip->locateName('xl/workbook.xml') !== false => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                default => null,
            };
        } finally {
            $zip->close();
        }
    }
}
