<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\LocksOrganization;
use App\Enums\OrganizationDocumentKind;
use App\Enums\ReviewStatus;
use App\Exceptions\ActionRefused;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\User;
use App\Support\Files\PrivateUpload;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Pièce de vérification d'une structure, ajoutée ou remplacée. Aucune n'est obligatoire : liste [à fournir] par l'OIC. */
class AddOrganizationDocument
{
    use LocksOrganization;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return ['kind' => ['required', Rule::enum(OrganizationDocumentKind::class)], ...self::replacementRules()];
    }

    /**
     * Remplacement : le type de la pièce est gardé.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function replacementRules(): array
    {
        return ['file' => PrivateUpload::rules(config('portail.organization.max_document_kb'))];
    }

    public function handle(Organization $organization, User $user, OrganizationDocumentKind $kind, UploadedFile $file): OrganizationDocument
    {
        return $this->store($organization, $user, $kind, $file);
    }

    /** L'ancienne pièce est retirée en même temps ; une pièce acceptée ne se remplace pas. */
    public function replace(OrganizationDocument $document, User $user, UploadedFile $file): OrganizationDocument
    {
        return $this->store($document->organization, $user, $document->kind, $file, $document);
    }

    private function store(Organization $organization, User $user, OrganizationDocumentKind $kind, UploadedFile $file, ?OrganizationDocument $replaced = null): OrganizationDocument
    {
        Gate::forUser($user)->authorize('manageDocuments', $organization);
        Validator::make(['kind' => $kind->value, 'file' => $file], self::rules())->validate();

        return PrivateUpload::transaction($file, "organizations/{$organization->uuid}", function (Closure $store) use ($organization, $user, $kind, $replaced) {
            $this->lockAs($user, 'manageDocuments', $organization);

            if ($replaced) {
                $current = $organization->documents()->findOrFail($replaced->getKey());

                if ($current->status === ReviewStatus::Accepted) {
                    throw ActionRefused::because('organization.document_locked');
                }

                $current->delete();
            }

            if ($organization->documents()->count() >= $max = config('portail.organization.max_documents')) {
                throw ActionRefused::because('organization.too_many_documents', ['max' => $max]);
            }

            $document = (new OrganizationDocument)->forceFill(['kind' => $kind, ...$store()]);
            $organization->documents()->save($document);
            $organization->logActivity('organization.document_added', ['kind' => $kind->value, 'replaced' => $replaced !== null], $user);

            return $document;
        });
    }
}
