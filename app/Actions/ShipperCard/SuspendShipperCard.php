<?php

namespace App\Actions\ShipperCard;

use App\Actions\ShipperCard\Concerns\LocksShipperCard;
use App\Enums\ShipperCardStatus;
use App\Events\ShipperCardChanged;
use App\Models\ShipperCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * active ou expiring → suspended (agent), avec un motif communiqué au chargeur (`suspension_reason`, et commentaire de
 * l'historique ; jamais dans le journal).
 */
class SuspendShipperCard
{
    use LocksShipperCard;

    /**
     * Champ du formulaire de suspension.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }

    public function handle(ShipperCard $card, User $agent, ?string $reason): ShipperCard
    {
        return DB::transaction(function () use ($card, $agent, $reason) {
            $this->lockAs($agent, 'suspend', $card);
            $reason = trim((string) $reason);
            Validator::make(['reason' => $reason], self::rules())->validate();

            $card->transitionTo(ShipperCardStatus::Suspended, $agent, $reason, ['suspension_reason' => $reason]);
            ShipperCardChanged::dispatch($card, ShipperCardChanged::SUSPENDED, $reason);

            return $card;
        });
    }
}
