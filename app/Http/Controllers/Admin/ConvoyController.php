<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ConvoyStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Convoy;
use App\Models\ConvoyEvent;
use App\Models\Vehicle;
use App\Support\Admin\ConvoyActivity;
use App\Support\Admin\TableSort;
use App\Support\Convoy\ConvoyPositions;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Suivi de tous les convois par l'OIC, en lecture : départ, arrivée et annulation viennent du chargeur ou du suivi GPS
 * (App\Actions\Convoy). Dernières positions en tableau, sans carte.
 */
class ConvoyController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $sort = TableSort::from($request, ['reference', 'created_at', 'last_position_at'], 'created_at', 'desc');
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $status = ConvoyStatus::tryFrom($filter('statut'));
        $term = mb_substr($filter('q'), 0, 40);

        $filtered = fn () => Convoy::query()->when($term !== '', fn (Builder $query) => $this->search($query, $term));

        return view('admin.convoys.index', [
            'convoys' => $sort->apply($filtered()->with('organization')
                ->withCount(['convoyVehicles', 'events as pending_alerts_count' => fn (Builder $query) => $query->pendingAlerts()])
                ->when($status, fn (Builder $query) => $query->where('status', $status)))->paginate(self::PER_PAGE),
            'sort' => $sort,
            'statuses' => ConvoyStatus::cases(),
            'status' => $status,
            'counts' => $filtered()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all(),
        ]);
    }

    public function show(string $convoy): View
    {
        $convoy = Convoy::query()->where('uuid', $convoy)->firstOrFail();
        $convoy->load([
            'organization', 'destinationCheckpoint', 'statusHistories.user',
            'convoyVehicles' => fn ($query) => $query->orderBy('id')->with(['vehicle', 'dutDocument']),
            'events' => fn ($query) => $query->with(['checkpoint', 'acknowledgedBy'])->latest('occurred_at')->latest('id'),
        ]);

        return view('admin.convoys.show', [
            'convoy' => $convoy,
            'positions' => ConvoyPositions::latest($convoy),
            'pendingAlerts' => $convoy->events->filter(fn (ConvoyEvent $event) => $event->isAlert() && $event->acknowledged_at === null)->values(),
            'plates' => $this->platesOf($convoy),
            'journal' => ActivityLog::query()->with('user')->whereMorphedTo('subject', $convoy)
                ->whereIn('action', array_column(ConvoyActivity::cases(), 'value'))->latest('id')->get(),
        ]);
    }

    /**
     * Référence, structure, origine, destination ou immatriculation d'un véhicule (espaces et tirets ignorés).
     *
     * @param  Builder<Convoy>  $query
     */
    private function search(Builder $query, string $term): void
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        $query->where(fn (Builder $query) => $query
            ->whereRaw("convoys.reference like ? escape '!'", [$like])
            ->orWhereRaw("convoys.origin like ? escape '!'", [$like])
            ->orWhereRaw("convoys.destination like ? escape '!'", [$like])
            ->orWhereHas('organization', fn (Builder $query) => $query->whereRaw("organizations.legal_name like ? escape '!'", [$like]))
            ->when(Vehicle::comparablePlate(str_replace(['\\', '%', '_'], '', $term)) !== '', fn (Builder $query) => $query
                ->orWhereHas('vehicles', fn (Builder $query) => $query->search($term))));
    }

    /** @return array<string, string> uuid du véhicule => immatriculation, pour les événements du suivi */
    private function platesOf(Convoy $convoy): array
    {
        return $convoy->convoyVehicles->filter(fn ($line) => $line->vehicle !== null)
            ->mapWithKeys(fn ($line) => [$line->vehicle->uuid => $line->vehicle->plate])->all();
    }
}
