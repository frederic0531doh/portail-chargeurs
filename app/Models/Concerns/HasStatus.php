<?php

namespace App\Models\Concerns;

use App\Enums\Contracts\Status;
use App\Exceptions\InvalidTransition;
use App\Models\StatusHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

/**
 * Cycle de vie d'un dossier. `transitionTo()` est réservé aux actions de App\Actions :
 * aucun contrôleur ne change un statut lui-même.
 */
trait HasStatus
{
    use LogsActivity;

    public function statusColumn(): string
    {
        return 'status';
    }

    public function currentStatus(): Status
    {
        return $this->getAttribute($this->statusColumn());
    }

    /** @return MorphMany<StatusHistory, $this> */
    public function statusHistories(): MorphMany
    {
        return $this->morphMany(StatusHistory::class, 'subject')->latest('id');
    }

    /**
     * Vérifie la transition sur la ligne verrouillée, l'enregistre avec son historique et la journalise.
     *
     * @param  array<string, mixed>  $attributes  colonnes mises à jour avec le statut
     *
     * @throws InvalidTransition
     */
    public function transitionTo(Status $to, ?User $by = null, ?string $comment = null, array $attributes = []): static
    {
        return DB::transaction(function () use ($to, $by, $comment, $attributes) {
            $column = $this->statusColumn();
            $from = static::query()->lockForUpdate()->findOrFail($this->getKey())->currentStatus();

            if (! $from->canTransitionTo($to)) {
                throw new InvalidTransition($this, $from, $to);
            }

            // L’instance peut être en retard sur la base : on repart du statut verrouillé.
            $this->forceFill([$column => $from])->syncOriginalAttribute($column);
            $this->forceFill([...$attributes, $column => $to])->save();

            $history = new StatusHistory(['from' => $from->value, 'to' => $to->value, 'comment' => $comment, 'user_id' => $by?->getKey()]);
            $this->statusHistories()->save($history);

            $this->logActivity($this->getMorphClass().'.'.$to->value, ['from' => $from->value, 'to' => $to->value], $by);

            return $this;
        });
    }
}
