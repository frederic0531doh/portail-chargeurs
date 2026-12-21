<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Convoy\CreateVehicle;
use App\Enums\TruckType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portail\Convoy\StoreVehicleRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Véhicules de la structure active, regroupés ensuite en convois. Le boîtier GPS est attribué par l'OIC seulement. */
class VehicleController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request): View|RedirectResponse
    {
        $organization = $request->user()->currentOrganization();
        $list = $organization->vehicles()->with(['activeConvoys' => fn ($query) => $query->select('convoys.id', 'convoys.uuid', 'convoys.reference', 'convoys.status')])
            ->orderBy('plate')->orderBy('id')->paginate(self::PER_PAGE);

        if ($list->isEmpty() && $list->currentPage() > 1) {
            return redirect($list->url($list->lastPage()));
        }

        return view('portail.app.convoys.vehicles', [
            'organization' => $organization,
            'list' => $list,
            'types' => ['' => __('portail.convoys.fleet.type_none')] + TruckType::options(),
        ]);
    }

    public function store(StoreVehicleRequest $request, CreateVehicle $create): RedirectResponse
    {
        $vehicle = $create->handle($request->user()->currentOrganization(), $request->user(), $request->validated());

        return to_route('app.convoys.vehicles')->with('success', __('portail.convoys.flash.vehicle_created', ['plate' => $vehicle->plate]));
    }
}
