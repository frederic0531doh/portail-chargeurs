<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\Catalog;
use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Contracts\View\View;

class ComponentDemoController extends Controller
{
    public function __invoke(Catalog $catalog): View
    {
        abort_unless(app()->isLocal(), 404);

        return view('portail.components', [
            'services' => $catalog->all()->take(4),
            'rows' => DemoData::recentFiles(),
        ]);
    }
}
