<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Enums\BscDocumentKind;
use App\Exceptions\ActionRefused;
use App\Models\BscDocument;
use App\Models\BscRequest;
use App\Models\User;
use App\Rules\RealDocument;
use App\Support\Files\FileName;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/** Pièce jointe : type lu dans le contenu, disque privé, chemin aléatoire, nom d'origine assaini. */
class AddBscDocument
{
    use LocksBsc;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(BscDocumentKind::class)],
            'file' => ['bail', 'required', 'file', 'max:'.config('portail.bsc.max_document_kb'), new RealDocument],
        ];
    }

    public function handle(BscRequest $bsc, User $user, BscDocumentKind $kind, UploadedFile $file): BscDocument
    {
        Gate::forUser($user)->authorize('update', $bsc);
        Validator::make(['kind' => $kind->value, 'file' => $file], self::rules())->validate();

        $path = null;

        try {
            return DB::transaction(function () use ($bsc, $user, $kind, $file, &$path) {
                $this->ensureEditable($this->lock($bsc));

                if ($bsc->documents()->count() >= $max = config('portail.bsc.max_documents')) {
                    throw ActionRefused::because('bsc.too_many_documents', ['max' => $max]);
                }

                $type = RealDocument::typeOf($file);
                $extension = RealDocument::TYPES[$type][0];
                $path = Storage::disk('private')->putFileAs("bsc/{$bsc->uuid}", $file, Str::uuid().'.'.$extension);

                $document = new BscDocument([
                    'kind' => $kind,
                    'path' => $path,
                    'original_name' => FileName::clean($file->getClientOriginalName(), $extension),
                ]);
                $document->forceFill(['mime_type' => $type, 'size' => $file->getSize()]);
                $bsc->documents()->save($document);
                $bsc->logActivity('bsc_request.document_added', ['kind' => $kind->value], $user);

                return $document;
            });
        } catch (Throwable $e) {
            // Rien en base : ne pas laisser de fichier orphelin.
            if ($path) {
                rescue(fn () => Storage::disk('private')->delete($path));
            }

            throw $e;
        }
    }
}
