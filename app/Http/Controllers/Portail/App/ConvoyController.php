<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Convoy\ArriveConvoy;
use App\Actions\Convoy\CancelConvoy;
use App\Actions\Convoy\CreateConvoy;
use App\Actions\Convoy\DepartConvoy;
use App\Actions\Convoy\ShareConvoy;
use App\Enums\ConvoyStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\BscScreen;
use App\Http\Controllers\Portail\Support\ConvoyScreen;
use App\Http\Requests\Portail\Convoy\StoreConvoyRequest;
use App\Models\Convoy;
use App\Models\ConvoyVehicle;
use App\Models\Organization;
use App\Models\VehiclePosition;
use App\Support\Convoy\ConvoyAbilities;
use App\Support\Convoy\ConvoyFields;
use App\Support\Convoy\ConvoyPositions;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Géolocalisation des convois (App-Geolocalisation.dc.html). Routes d'un convoi : `can:view,convoy` répond 404 hors de
 * la structure. Positions : interrogation toutes les 30 secondes par resources/js/portail.js.
 */
class ConvoyController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(private ConvoyScreen $screen) {}

    public function index(Request $request): View
    {
        $organization = $request->user()->currentOrganization();
        $convoys = $this->shown($organization);
        $list = $organization->convoys()->withCount('vehicles')->latest()->latest('id')->paginate(self::PER_PAGE, pageName: 'page');

        return view('portail.app.convoys.index', [
            'organization' => $organization,
            'convoys' => $convoys,
            'maps' => $convoys->mapWithKeys(fn (Convoy $convoy) => [$convoy->uuid => $this->screen->mapData($convoy)])->all(),
            'list' => $list,
            'longStops' => $this->screen->longStops($organization),
            'screen' => $this->screen,
        ]);
    }

    /** Dernières positions des convois de la carte (JSON, interrogé toutes les 30 secondes). */
    public function latest(Request $request): JsonResponse
    {
        $convoys = $this->shown($request->user()->currentOrganization());

        return $this->json([
            'updated' => __('portail.convoys.updated', ['time' => BscScreen::time(now())]),
            'convoys' => $convoys->map(fn (Convoy $convoy) => $this->screen->mapData($convoy))->values(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $organization = $request->user()->currentOrganization();

        if ($request->user()->cannot('submit', $organization)) {
            $request->session()->reflash(); // refus de CheckShownOrganization

            return to_route('app.convoys.index'); // la page explique pourquoi
        }

        return view('portail.app.convoys.create', [
            'organization' => $organization,
            'choices' => $this->screen->vehicleChoices($organization),
            'zones' => $this->screen->zoneOptions(),
            'canAddVehicle' => $request->user()->can('manageFleet', $organization),
        ]);
    }

    public function store(StoreConvoyRequest $request, CreateConvoy $create): RedirectResponse
    {
        $convoy = $create->handle($request->user()->currentOrganization(), $request->user(), $request->validated());

        return to_route('app.convoys.show', $convoy)->with('success', __('portail.convoys.flash.created'));
    }

    public function show(Request $request, Convoy $convoy): View
    {
        $convoy->load([...ConvoyScreen::relations(), 'organization'])->loadCount('vehicles');
        $events = $convoy->events()->with('checkpoint')->latest('occurred_at')->latest('id')
            ->limit((int) config('portail.convoys.events_shown'))->get();

        return view('portail.app.convoys.show', [
            'convoy' => $convoy,
            'map' => $this->screen->mapData($convoy),
            'events' => $events,
            'can' => ConvoyAbilities::for($request->user(), $convoy),
            'blockers' => $this->screen->blockers($request->user(), $convoy),
            'share' => $request->session()->get('convoy_share'),
            'screen' => $this->screen,
        ]);
    }

    /**
     * Points reçus après `depuis` (JSON), par véhicule, pour prolonger les tracés de la carte. Rappeler avec
     * `depuis = until` tant que `has_more` est vrai.
     */
    public function positions(Request $request, Convoy $convoy): JsonResponse
    {
        $since = $request->validate(['depuis' => ['nullable', 'string', ConvoyFields::dateRule()]])['depuis'] ?? null;
        $page = ConvoyPositions::since($convoy, ConvoyFields::parseDate($since), (int) config('portail.convoys.positions_per_page'));
        $lines = $convoy->convoyVehicles()->with('vehicle')->orderBy('id')->get();
        $byVehicle = $page['positions']->groupBy('vehicle_id');

        return $this->json([
            'status' => $convoy->status->value,
            'updated' => __('portail.convoys.updated', ['time' => BscScreen::time(now())]),
            'until' => $page['until']?->toIso8601String(),
            'has_more' => $page['has_more'],
            'vehicles' => $lines->map(fn (ConvoyVehicle $line) => [
                'uuid' => $line->vehicle->uuid,
                'positions' => ($byVehicle[$line->vehicle_id] ?? collect())->map(fn (VehiclePosition $position) => ConvoyScreen::position($position))->values(),
            ])->filter(fn (array $vehicle) => $vehicle['positions']->isNotEmpty())->values(),
        ]);
    }

    public function depart(Request $request, Convoy $convoy, DepartConvoy $depart): RedirectResponse
    {
        $depart->handle($convoy, $request->user());

        return to_route('app.convoys.show', $convoy)->with('success', __('portail.convoys.flash.departed'));
    }

    public function arrive(Request $request, Convoy $convoy, ArriveConvoy $arrive): RedirectResponse
    {
        $arrive->handle($convoy, $request->user());

        return to_route('app.convoys.show', $convoy)->with('success', __('portail.convoys.flash.arrived'));
    }

    public function cancel(Request $request, Convoy $convoy, CancelConvoy $cancel): RedirectResponse
    {
        $cancel->handle($convoy, $request->user());

        return to_route('app.convoys.show', $convoy)->with('success', __('portail.convoys.flash.cancelled'));
    }

    /** Le lien n'est montré qu'une fois, sur la fiche : il n'est gardé nulle part ailleurs. */
    public function share(Request $request, Convoy $convoy, ShareConvoy $share): RedirectResponse
    {
        $link = $share->handle($convoy, $request->user());

        return to_route('app.convoys.show', $convoy)->with('success', __('portail.convoys.flash.shared'))
            ->with('convoy_share', ['url' => $link['url'], 'expires' => BscScreen::moment($link['expires_at'])]);
    }

    /** @return Collection<int, Convoy> convois de la carte : en cours d'abord, puis les derniers arrivés */
    private function shown(Organization $organization): Collection
    {
        return $organization->convoys()->where('status', '!=', ConvoyStatus::Cancelled)
            ->with(ConvoyScreen::relations())->withCount('vehicles')
            ->orderByRaw('case when status in (?, ?, ?) then 0 else 1 end', array_map(fn (ConvoyStatus $status) => $status->value, Convoy::ACTIVE))
            ->latest()->latest('id')->limit(ConvoyScreen::SHOWN)->get();
    }

    /** Réponse lue par le JavaScript de la page, jamais gardée en cache. */
    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
