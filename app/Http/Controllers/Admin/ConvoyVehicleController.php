<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Convoy\AssignVehicleTracker;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignTrackerRequest;
use App\Models\Vehicle;
use App\Support\Admin\TableSort;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Véhicules des chargeurs et boîtiers GPS, attribués par l'OIC seulement (AssignVehicleTracker). */
class ConvoyVehicleController extends Controller
{
    private const PER_PAGE = 25;

    /** Filtre `?boitier=` : véhicules avec ou sans boîtier. */
    public const TRACKER_FILTERS = ['avec' => 'Avec boîtier', 'sans' => 'Sans boîtier'];

    public function index(Request $request): View
    {
        $sort = TableSort::from($request, ['plate', 'created_at'], 'created_at', 'desc');
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $term = mb_substr($filter('q'), 0, 40);
        $tracker = array_key_exists($filter('boitier'), self::TRACKER_FILTERS) ? $filter('boitier') : '';

        $vehicles = Vehicle::query()->with(['organization', 'activeConvoys'])
            ->when($term !== '', fn (Builder $query) => $this->search($query, $term))
            ->when($tracker === 'avec', fn (Builder $query) => $query->whereNotNull('tracker_id'))
            ->when($tracker === 'sans', fn (Builder $query) => $query->whereNull('tracker_id'));

        return view('admin.convoys.vehicles', [
            'vehicles' => $sort->apply($vehicles)->paginate(self::PER_PAGE),
            'sort' => $sort,
            'tracker' => $tracker,
        ]);
    }

    public function assignTracker(AssignTrackerRequest $request, string $vehicle, AssignVehicleTracker $action): RedirectResponse
    {
        $vehicle = Vehicle::query()->where('uuid', $vehicle)->firstOrFail();
        $hadTracker = $vehicle->isTracked();
        $action->handle($vehicle, $request->trackerId(), $request->user());

        $message = match (true) {
            $vehicle->isTracked() => "Boîtier {$vehicle->tracker_id} attribué au véhicule {$vehicle->plate}.",
            $hadTracker => "Boîtier retiré du véhicule {$vehicle->plate}. Ses positions ne sont plus reçues.",
            default => "Le véhicule {$vehicle->plate} n’a toujours pas de boîtier.",
        };

        return redirect()->to($this->backToList($request))->with('success', $message);
    }

    /**
     * Immatriculation (espaces et tirets ignorés), structure ou identifiant du boîtier.
     *
     * @param  Builder<Vehicle>  $query
     */
    private function search(Builder $query, string $term): void
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        $query->where(fn (Builder $query) => $query
            ->whereRaw("vehicles.tracker_id like ? escape '!'", [$like])
            ->orWhereHas('organization', fn (Builder $query) => $query->whereRaw("organizations.legal_name like ? escape '!'", [$like]))
            ->when(Vehicle::comparablePlate(str_replace(['\\', '%', '_'], '', $term)) !== '', fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query->search($term))));
    }

    /** Liste d'où vient l'agent (filtres, page), seulement si elle est bien celle des véhicules. */
    private function backToList(Request $request): string
    {
        $list = route('admin.convoys.vehicles.index');
        $previous = url()->previous();

        return str_starts_with($previous, $list) ? $previous : $list;
    }
}
