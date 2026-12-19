<?php

namespace App\Actions\Bsc;

use App\Actions\Bsc\Concerns\LocksBsc;
use App\Enums\BscStatus;
use App\Enums\ReviewStatus;
use App\Exceptions\ActionRefused;
use App\Models\BscDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Accepte ou refuse une pièce pendant l'instruction. Un refus exige un motif, lu par le chargeur. */
class ReviewBscDocument
{
    use LocksBsc;

    public function handle(BscDocument $document, User $agent, ReviewStatus $decision, ?string $reason = null): BscDocument
    {
        $bsc = $document->bscRequest;
        Gate::forUser($agent)->authorize('validate', $bsc); // même droit que la décision sur le dossier
        $reason = $decision === ReviewStatus::Rejected ? $this->validReason((string) $reason) : null;

        return DB::transaction(function () use ($document, $bsc, $agent, $decision, $reason) {
            if ($this->lock($bsc)->status !== BscStatus::InReview) {
                throw ActionRefused::because('bsc.not_in_review', ['status' => $bsc->status->label()]);
            }

            return $document->transitionTo($decision, $agent, $reason, [
                'comment' => $reason,
                'reviewed_by' => $agent->getKey(),
                'reviewed_at' => now(),
            ]);
        });
    }
}
