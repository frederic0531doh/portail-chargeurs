<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\LocksField;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Events\FieldRequestStatusChanged;
use App\Models\Convoy;
use App\Models\EscortMission;
use App\Models\FieldRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * in_review → confirmed. L'agent peut fixer un montant en XOF (aucun n'est calculé ni proposé) ; sans montant, rien
 * n'est à payer en ligne. Escorte : la mission est créée et le convoi lié reçoit son escorte, s'il est encore en cours
 * et sans autre escorte.
 */
class ConfirmFieldRequest
{
    use LocksField;

    /** Borne technique d'un montant saisi en XOF : pas un tarif. */
    private const MAX_AMOUNT = 999_999_999_999;

    /**
     * Champs du formulaire de confirmation.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'amount_xof' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'team_label' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @param  string|null  $teamLabel  équipe d'escorte, si elle est déjà connue */
    public function handle(FieldRequest $request, User $agent, ?int $amountXof = null, ?string $teamLabel = null): FieldRequest
    {
        Gate::forUser($agent)->authorize('confirm', $request);
        $teamLabel = trim((string) $teamLabel) ?: null;
        Validator::make(['amount_xof' => $amountXof, 'team_label' => $teamLabel], self::rules())->validate();

        return DB::transaction(function () use ($request, $agent, $amountXof, $teamLabel) {
            $this->lock($request);
            $request->transitionTo(FieldRequestStatus::Confirmed, $agent, attributes: ['confirmed_at' => now(), 'amount_xof' => $amountXof]);

            if ($amountXof !== null) {
                $request->logActivity('field_request.fee_set', ['amount_xof' => $amountXof], $agent);
            }

            if ($request->type === FieldRequestType::Escort) {
                $this->planEscort($request, $agent, $teamLabel);
            }

            FieldRequestStatusChanged::dispatch($request);

            return $request;
        });
    }

    private function planEscort(FieldRequest $request, User $agent, ?string $teamLabel): void
    {
        $mission = new EscortMission([
            'team_label' => $teamLabel,
            'departure_at' => $request->requested_for,
            'route' => array_values(array_filter([$request->details['from'] ?? null, $request->details['to'] ?? null])),
        ]);
        $request->escortMission()->save($mission);
        $mission->logActivity('escort_mission.created', ['field_request' => $request->reference], $agent);

        if ($request->convoy_id !== null) {
            Convoy::query()->whereKey($request->convoy_id)->whereIn('status', Convoy::ACTIVE)
                ->where(fn ($query) => $query->whereNull('escort_request_id')->orWhere('escort_request_id', $request->getKey()))
                ->update(['escorted' => true, 'escort_request_id' => $request->getKey()]);
        }
    }
}
