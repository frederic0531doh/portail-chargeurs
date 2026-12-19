<?php

namespace App\Http\Controllers\Portail\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Contracts\View\View;

class ConvoyController extends Controller
{
    public function index(): View
    {
        return view('portail.app.convoys.index', ['convoys' => DemoData::convoys()]);
    }

    public function show(string $convoy): View
    {
        // TODO portail-api : liaison {convoy:uuid} et policy view
        return view('portail.app.convoys.show', ['convoy' => DemoData::convoy($convoy) ?? abort(404)]);
    }
}
