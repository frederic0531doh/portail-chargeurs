<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\DashboardData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardData $data): View
    {
        $user = $request->user();

        return view('admin.dashboard', [
            'stats' => $data->stats($user),
            'assigned' => $data->assigned($user),
            'assignedCount' => $data->assignedCount($user),
            'services' => $data->requestsByService($user),
            'alerts' => $data->recentAlerts($user),
        ]);
    }
}
