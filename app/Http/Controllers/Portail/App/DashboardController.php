<?php

namespace App\Http\Controllers\Portail\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    /** `?q=` : recherche globale de la barre supérieure. */
    public function __invoke(Request $request): View
    {
        $query = $request->string('q')->trim()->limit(100, '')->toString();

        // TODO portail-api : recherche dans tous les dossiers de la structure (références, objets, convois)
        $files = collect(DemoData::recentFiles())
            ->when($query !== '', fn ($files) => $files->filter(
                fn (array $file) => Str::contains($file['reference'].' '.$file['subject'], $query, ignoreCase: true),
            ))
            ->values();

        return view('portail.app.dashboard', [
            'kpis' => DemoData::kpis(),
            'files' => $files,
            'query' => $query,
        ]);
    }
}
