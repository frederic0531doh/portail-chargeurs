<?php

namespace App\Support\Admin;

use App\Models\ActivityLog;
use App\Models\FieldRequest;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Événements du journal (`activity_logs.action`) affichés sur la fiche d'une demande de terrain : décisions de l'OIC,
 * lots, mission d'escorte, entrées et sorties de parc. Les changements de statut de la demande n'y sont pas : ils viennent
 * de `status_histories`, avec leur motif. Le journal ne contient ni immatriculation, ni marchandise, ni texte libre.
 */
enum FieldEvent: string
{
    case Assigned = 'field_request.assigned';
    case FeeSet = 'field_request.fee_set';
    case LotCreated = 'warehouse_lot.created';
    case LotReleased = 'warehouse_lot.batch_released';
    case MissionCreated = 'escort_mission.created';
    case MissionUpdated = 'escort_mission.updated';
    case MissionStarted = 'escort_mission.in_progress';
    case MissionDone = 'escort_mission.done';
    case MissionCancelled = 'escort_mission.cancelled';
    case TruckIn = 'parking.truck_checked_in';
    case TruckOut = 'parking.truck_checked_out';

    private const MISSION_FIELDS = ['team_label' => 'équipe', 'departure_at' => 'départ', 'route' => 'trajet'];

    public function label(): string
    {
        return match ($this) {
            self::Assigned => 'Demande confiée à un agent',
            self::FeeSet => 'Montant fixé',
            self::LotCreated => 'Lot entré en entrepôt',
            self::LotReleased => 'Sortie de lot enregistrée',
            self::MissionCreated => 'Mission d’escorte planifiée',
            self::MissionUpdated => 'Mission d’escorte modifiée',
            self::MissionStarted => 'Départ de l’escorte',
            self::MissionDone => 'Fin de la mission d’escorte',
            self::MissionCancelled => 'Mission d’escorte annulée',
            self::TruckIn => 'Entrée d’un camion au parc',
            self::TruckOut => 'Sortie d’un camion du parc',
        };
    }

    /**
     * Détails lisibles de `changes`. Seules les valeurs attendues sont rendues : toute autre donnée est tue.
     *
     * @param  array<string, mixed>|null  $changes
     * @param  array<string, string>  $agents  uuid => nom
     * @param  string|null  $subject  libellé de l'objet (lot, parc)
     * @return list<string>
     */
    public function details(?array $changes, array $agents = [], ?string $subject = null): array
    {
        $text = fn (string $key) => is_string($changes[$key] ?? null) ? $changes[$key] : '';

        $lines = match ($this) {
            self::Assigned => ['Agent' => $agents[$text('agent')] ?? 'compte supprimé'],
            self::FeeSet => ['Montant' => is_int($changes['amount_xof'] ?? null) ? Money::xof($changes['amount_xof']) : ''],
            self::LotCreated => ['Lot' => $subject ?? ''],
            self::LotReleased => [
                'Lot' => $subject ?? '',
                'Sortie' => is_int($changes['batch'] ?? null) ? 'n°'."\u{00A0}".$changes['batch'] : '',
                'Lot sorti' => ($changes['final'] ?? false) === true ? 'oui, dernière sortie' : '',
            ],
            self::MissionUpdated => ['Champs modifiés' => implode(', ', array_intersect_key(self::MISSION_FIELDS, array_flip(array_filter((array) ($changes['fields'] ?? []), 'is_string'))))],
            self::TruckIn, self::TruckOut => ['Parc' => $subject ?? ''],
            default => [],
        };

        $details = [];

        foreach ($lines as $label => $value) {
            if ($value !== '') {
                $details[] = "{$label} : {$value}";
            }
        }

        return $details;
    }

    /**
     * Événements d'une demande : la demande, ses lots, sa mission, et les passages au parc qui la citent.
     *
     * @param  list<int>  $lots
     */
    public static function for(FieldRequest $request, array $lots, ?int $mission, int $perPage = 25): LengthAwarePaginator
    {
        return ActivityLog::query()->with('user')->whereIn('action', self::cases())
            ->where(fn (Builder $query) => $query->whereMorphedTo('subject', $request)
                ->orWhere(fn (Builder $query) => $query->where('subject_type', 'warehouse_lot')->whereIn('subject_id', $lots))
                ->when($mission, fn (Builder $query, int $id) => $query->orWhere(fn (Builder $query) => $query->where('subject_type', 'escort_mission')->where('subject_id', $id)))
                ->orWhere(fn (Builder $query) => $query->where('subject_type', 'parking')
                    ->whereIn('action', [self::TruckIn, self::TruckOut])->where('changes->field_request', $request->reference)))
            ->latest('id')->paginate($perPage, pageName: 'journal');
    }
}
