<?php

namespace App\Support\Admin;

use App\Enums\ReviewStatus;
use App\Enums\VerificationStatus;
use App\Models\Organization;
use App\Models\StatusHistory;
use Illuminate\Database\Eloquent\Builder;

/**
 * File des structures. `waiting_since` : dernier passage en vérification (renvoi, information modifiée), sinon
 * l'inscription.
 */
final class OrganizationQueue
{
    /** @return Builder<Organization> */
    public static function query(): Builder
    {
        $organization = new Organization;
        $lastPending = StatusHistory::query()->select('created_at')
            ->whereColumn('subject_id', $organization->getQualifiedKeyName())
            ->where('subject_type', $organization->getMorphClass())
            ->where('to', VerificationStatus::Pending)
            ->latest('id')->limit(1);

        return Organization::query()->select('organizations.*')
            ->selectRaw("coalesce(({$lastPending->toSql()}), organizations.created_at) as waiting_since", $lastPending->getBindings())
            ->withCasts(['waiting_since' => 'datetime']);
    }

    /**
     * Structures en attente d'abord.
     *
     * @param  Builder<Organization>  $query
     * @return Builder<Organization>
     */
    public static function pendingFirst(Builder $query): Builder
    {
        return $query->orderByRaw('case when verification_status = ? then 0 else 1 end', [VerificationStatus::Pending->value]);
    }

    /**
     * Au moins une pièce que OrganizationDocument::isReviewable() permet de contrôler.
     *
     * @param  Builder<Organization>  $query
     * @return Builder<Organization>
     */
    public static function withDocumentsToReview(Builder $query): Builder
    {
        return $query->whereIn('verification_status', [VerificationStatus::Pending, VerificationStatus::Verified])
            ->whereHas('documents', fn (Builder $query) => $query->where('status', ReviewStatus::Pending));
    }

    /** `uuid` de la structure en attente qui suit celle-ci ; la première de la file si celle-ci n'y est plus. */
    public static function after(Organization $organization): ?string
    {
        $queue = self::query()->where('verification_status', VerificationStatus::Pending)
            ->orderBy('waiting_since')->orderBy('organizations.id')->toBase()->pluck('uuid');
        $position = $queue->search($organization->uuid);

        return $queue->get($position === false ? 0 : $position + 1);
    }
}
