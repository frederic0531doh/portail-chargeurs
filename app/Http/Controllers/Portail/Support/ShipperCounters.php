<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\FieldRequestType;
use App\Enums\SeminarRegistrationStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\Shipper\Counters;
use Illuminate\Support\Collection;

/** Compteurs du domaine (App\Support\Shipper\Counters), rangés par entrée du menu latéral. */
class ShipperCounters extends Counters
{
    public function __construct(User $user, private Organization $counted)
    {
        parent::__construct($user, $counted);
    }

    /** Entrée du menu latéral de chaque service de terrain. */
    public static function menuKey(FieldRequestType $type): string
    {
        return match ($type) {
            FieldRequestType::Parking => 'parc',
            FieldRequestType::BondedWarehouse => 'erd',
            FieldRequestType::Transit => 'transit',
            FieldRequestType::Escort => 'esc',
        };
    }

    /** Inscriptions en attente ou confirmées de la structure, pour une session du calendrier (à venir ou en cours). */
    public function seminarsOpen(): int
    {
        return $this->counted->seminarRegistrations()
            ->whereIn('status', [SeminarRegistrationStatus::Pending, SeminarRegistrationStatus::Confirmed])
            ->whereHas('session', fn ($query) => $query->calendar())
            ->count();
    }

    /** Tickets reçus ou en cours de la structure (Ticket::open()), quel que soit le demandeur. */
    public function ticketsOpen(): int
    {
        return $this->counted->tickets()->open()->count();
    }

    /** @return array<string, int> entrée du menu => dossiers en cours */
    public function menu(): array
    {
        $field = $this->fieldPending()->groupBy(fn (array $row) => self::menuKey($row['type']))
            ->map(fn (Collection $rows) => $rows->sum('total'));

        return [
            'bsc' => $this->bscPending(), 'geo' => $this->convoysActive(), ...$field, 'form' => $this->seminarsOpen(),
            'tickets' => $this->ticketsOpen(),
        ];
    }
}
