<?php

namespace App\Actions\Organization;

use App\Actions\Organization\Concerns\LocksOrganization;
use App\Enums\ReviewStatus;
use App\Events\OrganizationDocumentRejected;
use App\Exceptions\ActionRefused;
use App\Models\OrganizationDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Accepte ou refuse une pièce de structure (agent OIC). Un refus exige un motif, lu par le chargeur. */
class ReviewOrganizationDocument
{
    use LocksOrganization;

    public function handle(OrganizationDocument $document, User $agent, ReviewStatus $decision, ?string $reason = null): OrganizationDocument
    {
        $organization = $document->organization;
        Gate::forUser($agent)->authorize('review', $organization); // même droit que la décision sur la structure

        $reason = $decision === ReviewStatus::Rejected
            ? Validator::make(['reason' => trim((string) $reason)], RejectOrganization::rules())->validate()['reason']
            : null;

        return DB::transaction(function () use ($document, $organization, $agent, $decision, $reason) {
            $this->lock($organization);
            $document->setRawAttributes($organization->documents()->findOrFail($document->getKey())->getAttributes(), true);

            if (! $document->isReviewable()) {
                throw ActionRefused::because('organization.document_not_reviewable', ['status' => $organization->verification_status->label()]);
            }

            $document->transitionTo($decision, $agent, $reason, [
                'comment' => $reason,
                'reviewed_by' => $agent->getKey(),
                'reviewed_at' => now(),
            ]);

            if ($decision === ReviewStatus::Rejected) {
                OrganizationDocumentRejected::dispatch($organization, $document->kind, $reason);
            }

            return $document;
        });
    }
}
