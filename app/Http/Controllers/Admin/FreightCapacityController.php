<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Freight\ModerateFreightCapacity;
use App\Enums\FreightCapacityStatus;
use App\Enums\TruckType;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\FreightCapacity;
use App\Support\Admin\CsvExport;
use App\Support\Admin\FreightRegister;
use App\Support\Admin\RecordAction;
use App\Support\Admin\TableSort;
use App\Support\DisplayDate;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Camions disponibles publiés par les transporteurs, et retrait par l'OIC avec un motif (ModerateFreightCapacity). */
class FreightCapacityController extends Controller
{
    private const PER_PAGE = 25;

    private const SORTABLE = ['created_at', 'available_from'];

    public function index(Request $request): View
    {
        $sort = TableSort::from($request, self::SORTABLE, 'created_at', 'desc');
        [$filtered, $status, $filters] = $this->filters($request);

        return view('admin.freight.capacities', [
            'capacities' => $sort->apply($filtered()->with('organization')
                ->when($status, fn (Builder $query) => $query->where('freight_capacities.status', $status)))->paginate(self::PER_PAGE),
            'sort' => $sort,
            'statuses' => FreightCapacityStatus::cases(),
            'status' => $status,
            'counts' => $filtered()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all(),
            'filters' => $filters,
        ]);
    }

    /** Liste filtrée comme à l'écran, sans pagination. */
    public function export(Request $request): StreamedResponse
    {
        $sort = TableSort::from($request, self::SORTABLE, 'created_at', 'desc');
        [$filtered, $status] = $this->filters($request);
        $capacities = $sort->apply($filtered()->with('organization')
            ->when($status, fn (Builder $query) => $query->where('freight_capacities.status', $status)));
        $day = fn ($at) => DisplayDate::format($at, 'DD/MM/YYYY');

        return CsvExport::download('camions-disponibles', [
            'Transporteur', 'Origine', 'Destination', 'Type de camion', 'Capacité (t)', 'Nombre de camions',
            'Disponible du', 'Disponible au', 'Publié le', 'Statut', 'Retiré par l’OIC',
        ], $capacities->lazy(200)->map(fn (FreightCapacity $capacity) => [
            $capacity->organization->legal_name, $capacity->origin, $capacity->destination, $capacity->truck_type?->label(),
            FreightRegister::number($capacity->capacity_t), $capacity->trucks_count,
            $day($capacity->available_from), $day($capacity->available_to), DisplayDate::format($capacity->created_at, 'DD/MM/YYYY HH:mm'),
            $capacity->status->label(), FreightRegister::isModerated($capacity) ? 'Oui' : 'Non',
        ]));
    }

    public function show(string $capacity): View
    {
        $capacity = $this->find($capacity);
        $capacity->load(['organization', 'creator', 'statusHistories.user']);

        return view('admin.freight.capacity', [
            'capacity' => $capacity,
            'actions' => [
                RecordAction::transition('moderate', 'Retirer ces camions', route('admin.freight.capacities.moderate', $capacity), $capacity, 'moderate', FreightCapacityStatus::Cancelled, 'error', reason: true,
                    confirm: 'Les camions quittent aussitôt la place de marché.',
                    reasonHint: 'communiqué au transporteur',
                    reasonHelp: 'Ce texte est envoyé par e-mail et dans le portail aux membres actifs du transporteur. N’y mettez aucune note interne.',
                    warning: 'Le retrait est définitif : ces camions ne pourront pas être remis en ligne par l’OIC.',
                    dismiss: 'Ne pas retirer'),
            ],
        ]);
    }

    public function moderate(ReasonRequest $request, string $capacity, ModerateFreightCapacity $action): RedirectResponse
    {
        $capacity = $this->find($capacity);
        $response = redirect()->route('admin.freight.capacities.show', $capacity);

        try {
            $action->handle($capacity, $request->user(), $request->reason());
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        return $response->with('success', 'Camions retirés de la place de marché. Le transporteur en est prévenu, avec le motif.');
    }

    /**
     * @return array{0: callable(): Builder<FreightCapacity>, 1: ?FreightCapacityStatus, 2: array{q: string, camion: string, du: string, au: string}}
     */
    private function filters(Request $request): array
    {
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $status = FreightCapacityStatus::tryFrom($filter('statut'));
        $truck = TruckType::tryFrom($filter('camion'));
        $term = mb_substr($filter('q'), 0, FreightRegister::SEARCH_LENGTH);

        $filtered = fn () => FreightRegister::capacitiesPublishedBetween(FreightCapacity::query(), $filter('du'), $filter('au'))
            ->when($term !== '', fn (Builder $query) => FreightRegister::searchCapacities($query, $term))
            ->when($truck, fn (Builder $query) => $query->where('freight_capacities.truck_type', $truck));

        return [$filtered, $status, ['q' => $term, 'camion' => $truck->value ?? '', 'du' => $filter('du'), 'au' => $filter('au')]];
    }

    private function find(string $uuid): FreightCapacity
    {
        return FreightCapacity::query()->where('uuid', $uuid)->firstOrFail();
    }
}
