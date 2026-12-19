<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\BscStatus;
use App\Enums\ConvoyStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * Dossiers en cours de la structure active, comptés par statut et lus une seule fois par requête HTTP :
 * menu latéral, barre supérieure et tableau de bord. Lecture seule, toujours limitée à cette structure.
 */
class ShipperCounters
{
    /** Convoi parti et pas encore arrivé, même à l'arrêt. */
    public const CONVOY_ACTIVE = [ConvoyStatus::EnRoute, ConvoyStatus::Stopped];

    /** BSC envoyé à l'OIC et pas encore clos : instruction, pièce ou paiement attendu. */
    private const BSC_PENDING = [BscStatus::Submitted, BscStatus::InReview, BscStatus::Incomplete, BscStatus::AwaitingPayment];

    /** Demande de terrain qui attend une réponse de l'OIC. */
    private const FIELD_PENDING = [FieldRequestStatus::Submitted, FieldRequestStatus::InReview];

    private const KEY = 'portail.counters.';

    public function __construct(private User $user, private Organization $organization) {}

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

    /** @return array<string, int> entrée du menu => dossiers en cours */
    public function menu(): array
    {
        $field = $this->fieldPending()->groupBy(fn (array $row) => self::menuKey($row['type']))
            ->map(fn (Collection $rows) => $rows->sum('total'));

        return ['bsc' => $this->bscPending(), 'geo' => $this->convoysActive(), ...$field];
    }

    public function notifications(): int
    {
        return $this->once('notifications', fn () => $this->user->unreadNotifications()->count());
    }

    public function bscPending(): int
    {
        return (int) $this->bsc()->only(array_column(self::BSC_PENDING, 'value'))->sum();
    }

    /** @return Collection<string, int> statut => nombre de BSC */
    public function bsc(): Collection
    {
        return $this->once('bsc', fn () => $this->organization->bscRequests()->toBase()
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'));
    }

    public function convoysActive(): int
    {
        return (int) $this->convoys()->sum('total');
    }

    /** Position la plus récente des convois en route, ou null si aucune n'a été reçue. */
    public function lastPositionAt(): ?CarbonImmutable
    {
        $last = $this->convoys()->max('last_position');

        return $last ? CarbonImmutable::parse($last, config('app.timezone')) : null;
    }

    /** @return Collection<int, array{type: FieldRequestType, status: FieldRequestStatus, total: int}> */
    public function fieldPending(): Collection
    {
        return $this->once('field', fn () => $this->organization->fieldRequests()->toBase()
            ->whereIn('status', self::FIELD_PENDING)
            ->selectRaw('type, status, count(*) as total')->groupBy('type', 'status')->get()
            ->map(fn (object $row) => [
                'type' => FieldRequestType::from($row->type),
                'status' => FieldRequestStatus::from($row->status),
                'total' => (int) $row->total,
            ]));
    }

    /** @return Collection<int, object{status: string, total: int, last_position: ?string}> */
    private function convoys(): Collection
    {
        return $this->once('convoys', fn () => $this->organization->convoys()->toBase()
            ->whereIn('status', self::CONVOY_ACTIVE)
            ->selectRaw('status, count(*) as total, max(last_position_at) as last_position')->groupBy('status')->get());
    }

    private function once(string $name, Closure $read): mixed
    {
        $attributes = request()->attributes;
        $key = self::KEY."{$this->user->id}.{$this->organization->id}.{$name}";

        if (! $attributes->has($key)) {
            $attributes->set($key, $read());
        }

        return $attributes->get($key);
    }
}
