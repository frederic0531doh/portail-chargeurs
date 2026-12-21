<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Freight\CloseFreightCapacity;
use App\Actions\Freight\PublishFreightCapacity;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portail\Freight\StoreFreightCapacityRequest;
use App\Models\FreightCapacity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Camions disponibles d'un transporteur. « Plus disponible » : `can:view,capacity` répond 404 hors de la place de marché. */
class FreightCapacityController extends Controller
{
    /** Au nom de la structure active ; la route porte CheckShownOrganization. */
    public function store(StoreFreightCapacityRequest $request, PublishFreightCapacity $publish): RedirectResponse
    {
        $publish->handle($request->user()->currentOrganization(), $request->user(), $request->validated());

        return to_route('app.freight.index', ['onglet' => 'publications'])->with('success', __('portail.freight.flash.capacity_published'));
    }

    public function close(Request $request, FreightCapacity $capacity, CloseFreightCapacity $close): RedirectResponse
    {
        $close->handle($capacity, $request->user());

        return back()->with('success', __('portail.freight.flash.capacity_closed'));
    }
}
