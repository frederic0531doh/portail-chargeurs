<?php

namespace App\Http\Controllers\Portail\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Contracts\View\View;

class FieldController extends Controller
{
    /** Type dans l'URL => entrée du menu latéral. */
    public const TYPES = ['parcs' => 'parc', 'entrepot' => 'erd', 'transit' => 'transit', 'escorte' => 'esc'];

    public function index(string $type = 'escorte'): View
    {
        return view('portail.app.field.index', [
            'types' => self::TYPES,
            'type' => $type,
            'requests' => DemoData::fieldRequests(),
        ]);
    }
}
