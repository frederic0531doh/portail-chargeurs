<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        // TODO portail-api : Service et Notice
        return view('portail.home', [
            'services' => DemoData::services(),
            'notices' => DemoData::notices(),
        ]);
    }
}
