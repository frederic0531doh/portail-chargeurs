<?php

namespace App\Support\Admin;

use App\Enums\BscStatus;
use App\Models\BscRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** File des BSC. `sent_at` : premier envoi à l'OIC, d'où se compte l'ancienneté. */
final class BscQueue
{
    /** Dossiers qui attendent l'OIC : badge du menu, tête de file, dossier suivant. */
    public const TO_INSTRUCT = [BscStatus::Submitted, BscStatus::InReview];

    /** Valeurs du filtre `?agent=`, en plus de l'`uuid` d'un agent. */
    public const MINE = 'moi';

    public const UNASSIGNED = 'aucun';

    /**
     * Dossiers envoyés à l'OIC. Un brouillon n'est jamais montré, même annulé ensuite par le chargeur.
     *
     * @return Builder<BscRequest>
     */
    public static function received(): Builder
    {
        return BscRequest::query()->whereNot('bsc_requests.status', BscStatus::Draft)
            ->where(fn (Builder $query) => $query->whereNot('bsc_requests.status', BscStatus::Cancelled)->orWhereNotNull('bsc_requests.submitted_at'));
    }

    /**
     * @param  Builder<BscRequest>  $query
     * @return Builder<BscRequest>
     */
    public static function withSentAt(Builder $query): Builder
    {
        return $query->select('bsc_requests.*')
            ->selectRaw('coalesce(bsc_requests.submitted_at, bsc_requests.created_at) as sent_at')
            ->withCasts(['sent_at' => 'datetime']);
    }

    /**
     * Dossiers à instruire d'abord.
     *
     * @param  Builder<BscRequest>  $query
     * @return Builder<BscRequest>
     */
    public static function toInstructFirst(Builder $query): Builder
    {
        return $query->orderByRaw('case when bsc_requests.status in (?, ?) then 0 else 1 end', array_column(self::TO_INSTRUCT, 'value'));
    }

    /**
     * Référence, structure ou connaissement.
     *
     * @param  Builder<BscRequest>  $query
     * @return Builder<BscRequest>
     */
    public static function search(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return $query->where(fn (Builder $query) => $query
            ->whereRaw("bsc_requests.reference like ? escape '!'", [$like])
            ->orWhereRaw("bsc_requests.bill_of_lading like ? escape '!'", [$like])
            ->orWhereHas('organization', fn (Builder $query) => $query->whereRaw("organizations.legal_name like ? escape '!'", [$like])));
    }

    /**
     * @param  Builder<BscRequest>  $query
     * @param  string  $agent  MINE, UNASSIGNED ou `uuid` d'un agent
     * @return Builder<BscRequest>
     */
    public static function forAgent(Builder $query, string $agent, User $user): Builder
    {
        return match ($agent) {
            self::MINE => $query->where('assigned_to', $user->getKey()),
            self::UNASSIGNED => $query->whereNull('assigned_to'),
            default => $query->whereHas('assignee', fn (Builder $query) => $query->where('users.uuid', $agent)),
        };
    }

    /**
     * `uuid` du dossier à instruire qui suit celui-ci ; le premier de la file si celui-ci n'y est plus. Les dossiers
     * confiés à un collègue sont passés.
     */
    public static function after(BscRequest $bsc, User $user): ?string
    {
        $queue = self::withSentAt(self::received())->whereIn('status', self::TO_INSTRUCT)
            ->where(fn (Builder $query) => $query->whereNull('assigned_to')->orWhere('assigned_to', $user->getKey())->orWhere('id', $bsc->getKey()))
            ->orderBy('sent_at')->orderBy('bsc_requests.id')->toBase()->pluck('uuid');
        $position = $queue->search($bsc->uuid);

        return $queue->get($position === false ? 0 : $position + 1);
    }
}
