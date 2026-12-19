<?php

namespace App\Http\Controllers\Portail;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class ServiceController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->to(route('home').'/#services');
    }

    public function show(string $service): View
    {
        // TODO portail-api : liaison de route {service:slug} vers le modèle Service
        return view('portail.services.show', [
            'service' => DemoData::service($service) ?? abort(404),
        ]);
    }
}
