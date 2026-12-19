<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ShipperFileResource;
use App\Models\Convoy;
use App\Support\Shipper\Counters;
use App\Support\Shipper\Files;
use App\Support\Shipper\Overview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Compteurs, dossiers récents, convois en route et carte du chargeur de la structure active. */
    public function __invoke(Request $request): JsonResponse
    {
        $organization = $request->user()->currentOrganization();
        $counters = new Counters($request->user(), $organization);
        $overview = new Overview($organization);
        $card = $overview->card();

        return response()->json(['data' => [
            'counters' => [
                'bsc_pending' => $counters->bscPending(),
                'dut_issued_this_month' => $overview->dutIssuedThisMonth(),
                'dut_in_transit' => $overview->dutInTransit(),
                'convoys_active' => $counters->convoysActive(),
                'field_requests_pending' => (int) $counters->fieldPending()->sum('total'),
                'unread_notifications' => $counters->notifications(),
            ],
            'recent_files' => ShipperFileResource::collection((new Files($organization))->recent()),
            'active_convoys' => $overview->convoys()->map(fn (Convoy $convoy) => [
                'uuid' => $convoy->uuid,
                'reference' => $convoy->reference,
                'status' => $convoy->status->value,
                'status_label' => $convoy->status->label(),
                'origin' => $convoy->origin,
                'destination' => $convoy->destination,
                'escorted' => $convoy->escorted,
                'vehicles_count' => (int) $convoy->vehicles_count,
                'progress' => Overview::progress($convoy),
                'eta' => $convoy->eta?->toIso8601String(),
                'last_position_at' => $convoy->last_position_at?->toIso8601String(),
                'is_live' => Overview::isRecent($convoy->last_position_at),
            ])->all(),
            'card' => $card ? [
                'uuid' => $card->uuid,
                'number' => $card->number, // null : [à fournir]
                'status' => $card->status->value,
                'status_label' => $card->status->label(),
                'expires_at' => $card->expires_at?->toIso8601String(),
            ] : null,
        ]]);
    }
}
