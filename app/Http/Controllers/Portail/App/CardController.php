<?php

namespace App\Http\Controllers\Portail\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class CardController extends Controller
{
    public function show(): View
    {
        // TODO portail-api : ShipperCard, SeminarSession, ObservatoryPublication
        return view('portail.app.card', [
            'organization' => DemoData::organization(),
            'seminars' => DemoData::seminars(),
        ]);
    }

    public function seminars(): RedirectResponse
    {
        return redirect()->to(route('app.card').'#seminaires');
    }
}
