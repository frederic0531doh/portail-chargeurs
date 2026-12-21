<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\FreightRegister;
use App\Support\Admin\FreightStatistics;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Statistiques de la Bourse de Fret : offres publiées, issues, taux d'attribution, propositions et camions. */
class FreightStatisticsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filter = fn (string $key) => is_string($value = $request->query($key)) && FreightRegister::day(trim($value)) ? trim($value) : '';

        return view('admin.freight.statistics', [
            'stats' => FreightStatistics::between($filter('du'), $filter('au')),
            'from' => $filter('du'),
            'to' => $filter('au'),
        ]);
    }
}
