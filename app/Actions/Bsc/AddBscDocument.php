<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Enums\BscDocumentKind;
use App\Exceptions\ActionRefused;
use App\Models\BscDocument;
use App\Models\BscRequest;
use App\Models\User;
use App\Support\Files\PrivateUpload;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Pièce jointe d'un BSC modifiable (réception du fichier : PrivateUpload). */
class AddBscDocument
{
    use LocksBsc;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(BscDocumentKind::class)],
            'file' => PrivateUpload::rules(config('portail.bsc.max_document_kb')),
        ];
    }

    public function handle(BscRequest $bsc, User $user, BscDocumentKind $kind, UploadedFile $file): BscDocument
    {
        Gate::forUser($user)->authorize('update', $bsc);
        Validator::make(['kind' => $kind->value, 'file' => $file], self::rules())->validate();

        return PrivateUpload::transaction($file, "bsc/{$bsc->uuid}", function (Closure $store) use ($bsc, $user, $kind) {
            $this->ensureEditable($this->lock($bsc));

            if ($bsc->documents()->count() >= $max = config('portail.bsc.max_documents')) {
                throw ActionRefused::because('bsc.too_many_documents', ['max' => $max]);
            }

            $document = (new BscDocument)->forceFill(['kind' => $kind, ...$store()]);
            $bsc->documents()->save($document);
            $bsc->logActivity('bsc_request.document_added', ['kind' => $kind->value], $user);

            return $document;
        });
    }
}
