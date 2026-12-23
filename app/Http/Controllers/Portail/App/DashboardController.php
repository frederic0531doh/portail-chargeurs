<?php

namespace App\Http\Controllers\Portail\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\Catalog;
use App\Http\Controllers\Portail\Support\ShipperCounters;
use App\Http\Controllers\Portail\Support\ShipperDashboard;
use App\Http\Controllers\Portail\Support\ShipperFiles;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    /** `?q=` : recherche globale de la barre supérieure, dans les dossiers de la structure active. */
    public function __invoke(Request $request, Catalog $catalog): View
    {
        $organization = $request->user()->currentOrganization();
        $counters = new ShipperCounters($request->user(), $organization);
        $dashboard = new ShipperDashboard($organization, $counters);
        $files = new ShipperFiles($organization);

        $query = $request->query('q');
        $query = is_string($query) ? Str::limit(trim(mb_scrub($query)), 100, '') : '';
        $rows = $query === '' ? $files->recent() : $files->search($query);
        $convoys = $dashboard->convoys();

        return view('portail.app.dashboard', [
            'organization' => $organization,
            'card' => $dashboard->card(),
            'kpis' => $dashboard->kpis(),
            'query' => $query,
            'files' => $rows->take(ShipperFiles::SEARCH_LIMIT),
            'truncated' => $rows->count() > ShipperFiles::SEARCH_LIMIT,
            'convoys' => $convoys,
            'otherConvoys' => $counters->convoysActive() - $convoys->count(),
            'live' => $dashboard->isLive(),
            'services' => $catalog->all(),
            'seminar' => $dashboard->nextSeminar(),
            'publication' => $dashboard->lastPublication($request->user()),
        ]);
    }
}
