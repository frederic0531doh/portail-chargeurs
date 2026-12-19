<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Contracts\View\View;

class ComponentDemoController extends Controller
{
    public function __invoke(): View
    {
        abort_unless(app()->isLocal(), 404);

        return view('portail.components', [
            'services' => DemoData::services(),
            'rows' => DemoData::recentFiles(),
        ]);
    }
}
