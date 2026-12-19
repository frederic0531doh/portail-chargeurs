<?php

namespace App\Http\Controllers\Portail\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class FreightController extends Controller
{
    private const TABS = ['offres', 'camions', 'publications'];

    public function index(Request $request): View
    {
        $tab = $request->query('onglet', self::TABS[0]);
        abort_unless(in_array($tab, self::TABS, true), 404);

        return view('portail.app.freight.index', [
            'tabs' => self::TABS,
            'tab' => $tab,
            'rows' => DemoData::freight($tab),
        ]);
    }
}
