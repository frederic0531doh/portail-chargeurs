<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Field\AssignFieldRequest;
use App\Actions\Field\CompleteFieldRequest;
use App\Actions\Field\ConfirmFieldRequest;
use App\Actions\Field\RejectFieldRequest;
use App\Actions\Field\TakeFieldRequest;
use App\Enums\EscortMissionStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\WarehouseDuration;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FieldConfirmationRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\ActivityLog;
use App\Models\FieldRequest;
use App\Models\Parking;
use App\Models\User;
use App\Models\WarehouseLot;
use App\Support\Admin\CsvExport;
use App\Support\Admin\FieldEvent;
use App\Support\Admin\FieldQueue;
use App\Support\Admin\FreightRegister;
use App\Support\Admin\QueueCounts;
use App\Support\Admin\RecordAction;
use App\Support\Admin\TableSort;
use App\Support\DisplayDate;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Instruction des demandes de terrain (parcs, entrepôt réel sous douane, transit, escorte) : une file par service et une
 * fiche commune. Chaque décision appelle l'action métier (App\Actions\Field).
 */
class FieldRequestController extends Controller
{
    private const PER_PAGE = 25;

    private const SORTABLE = ['reference', 'requested_for', 'sent_at'];

    /** @param  string  $type  valeur de FieldRequestType, fixée par la route */
    public function index(Request $request, string $type): View
    {
        $type = FieldRequestType::from($type);
        $user = $request->user();
        $sort = TableSort::from($request, self::SORTABLE, 'sent_at');
        [$filtered, $status, $filters] = $this->filters($request, $type);

        $requests = FieldQueue::withSentAt($filtered())->with(['organization', 'assignee'])
            ->when($status, fn (Builder $query) => $query->where('field_requests.status', $status))
            ->when($sort->column === 'sent_at', FieldQueue::toInstructFirst(...));
        $page = $sort->apply($requests)->paginate(self::PER_PAGE);

        if ($type === FieldRequestType::Parking) {
            FieldRequest::loadParkings($page->getCollection());
        }

        return view('admin.field.index', [
            'type' => $type,
            'module' => FieldQueue::module($type),
            'requests' => $page,
            'sort' => $sort,
            'statuses' => FieldQueue::statuses(),
            'status' => $status,
            'counts' => $filtered()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all(),
            'filters' => $filters,
            'agents' => [
                FieldQueue::MINE => 'Mes dossiers',
                FieldQueue::UNASSIGNED => 'Sans instructeur',
                // Avec les anciens instructeurs : leurs dossiers sont à confier à un autre.
                ...User::query()->whereIn('id', AssignFieldRequest::officers()->select('id'))
                    ->orWhereIn('id', FieldQueue::received($type)->whereNotNull('assigned_to')->select('assigned_to'))
                    ->orderBy('name')->get(['id', 'uuid', 'name', 'is_active'])
                    ->mapWithKeys(fn (User $officer) => [$officer->uuid => $officer->name.($officer->is_active ? '' : ' (compte désactivé)')]),
            ],
            'mine' => FieldQueue::received($type)->where('assigned_to', $user->getKey())->whereIn('status', FieldRequest::OPEN)->count(),
        ]);
    }

    /** Liste filtrée comme à l'écran (statut, recherche, instructeur, période), sans pagination. */
    public function export(Request $request, string $type): StreamedResponse
    {
        $type = FieldRequestType::from($type);
        $sort = TableSort::from($request, self::SORTABLE, 'sent_at');
        [$filtered, $status] = $this->filters($request, $type);
        $requests = $sort->apply(FieldQueue::withSentAt($filtered())->with(['organization', 'assignee'])
            ->when($status, fn (Builder $query) => $query->where('field_requests.status', $status)));
        $date = fn ($at, string $format = 'DD/MM/YYYY HH:mm') => DisplayDate::format($at, $format);
        $labels = $this->labels($type);
        $keys = array_keys($labels);
        $parkings = $type === FieldRequestType::Parking ? Parking::query()->withTrashed()->pluck('name', 'id') : collect();

        return CsvExport::download('demandes-'.$type->segment(), [
            'Référence', 'Structure', 'Date souhaitée', ...array_values($labels), 'Statut', 'Instructeur', 'Envoyée le', 'Confirmée le', 'Montant (FCFA)',
        ], $requests->lazy(200)->map(fn (FieldRequest $field) => [
            $field->reference, $field->organization->legal_name, $date($field->requested_for),
            ...array_map(fn (string $key) => $this->exportValue($field, $key, $parkings->all()), $keys),
            $field->status->label(), $field->assignee?->name, $date($field->sent_at), $date($field->confirmed_at), $field->amount_xof,
        ]));
    }

    public function show(Request $request, string $fieldRequest): View
    {
        $user = $request->user();
        $field = $this->find($fieldRequest);
        Gate::authorize('view', $field);
        $field->load([
            'organization', 'creator', 'assignee', 'statusHistories.user', 'bscRequest', 'dutDocument', 'convoy', 'escortMission',
            'warehouseLots' => fn ($query) => $query->orderBy('entered_at')->orderBy('id'),
            'parkingStays' => fn ($query) => $query->with(['parking' => fn ($query) => $query->withTrashed(), 'agent', 'checkedOutBy'])->latest('checked_in_at')->latest('id'),
            'payments' => fn ($query) => $query->latest('id'),
        ]);
        $colleague = $field->assignee !== null && ! $field->assignee->is($user) ? $field->assignee : null;
        $mission = $field->escortMission;
        $events = FieldEvent::for($field, $field->warehouseLots->modelKeys(), $mission?->getKey(), self::PER_PAGE);
        $next = FieldQueue::after($field, $user);
        $blocker = $this->blocker($field);

        return view('admin.field.show', [
            'field' => $field,
            'type' => $field->type,
            'module' => FieldQueue::module($field->type),
            'labels' => $this->labels($field->type),
            'parking' => $field->type === FieldRequestType::Parking ? $field->chosenParking() : null,
            'colleague' => $colleague,
            'blocker' => $blocker,
            'actions' => $this->decisions($field, $colleague, $blocker),
            'assignment' => $this->assignment($field, $user),
            'missionActions' => $mission ? $this->missionActions($field) : [],
            'lotActions' => $this->lotActions($field),
            'next' => $next ? route('admin.field.show', $next) : null,
            'events' => $events,
            'agentNames' => User::query()->whereIn('uuid', collect($events->items())->map(fn (ActivityLog $log) => $log->changes['agent'] ?? null)->filter(fn (mixed $value) => is_string($value)))
                ->pluck('name', 'uuid')->all(),
            'eventSubjects' => $this->eventSubjects($field, $events->items()),
        ]);
    }

    public function take(Request $request, string $fieldRequest, TakeFieldRequest $action): RedirectResponse
    {
        return $this->run($fieldRequest, fn (FieldRequest $field) => $action->handle($field, $request->user()),
            fn (FieldRequest $field) => "Demande {$field->reference} prise en charge : elle vous est confiée.");
    }

    public function assign(Request $request, string $fieldRequest, AssignFieldRequest $action): RedirectResponse
    {
        $uuid = $request->input('agent');
        $agent = is_string($uuid) ? AssignFieldRequest::officers()->where('uuid', $uuid)->first() : null;

        if ($agent === null) {
            throw ValidationException::withMessages(['agent' => __('domain.field_request_agent_invalid')]);
        }

        return $this->run($fieldRequest, fn (FieldRequest $field) => $action->handle($field, $request->user(), $agent),
            fn (FieldRequest $field) => "Demande {$field->reference} confiée à {$agent->name}.");
    }

    public function confirm(FieldConfirmationRequest $request, string $fieldRequest, ConfirmFieldRequest $action): RedirectResponse
    {
        $amount = $request->amount();

        return $this->run($fieldRequest, fn (FieldRequest $field) => $action->handle($field, $request->user(), $amount, $request->teamLabel()),
            fn (FieldRequest $field) => "Demande {$field->reference} confirmée"
                .($amount === null ? ', sans frais à payer en ligne.' : ' : '.Money::xof($amount).' à payer.')
                .($field->type === FieldRequestType::Escort ? ' La mission d’escorte est planifiée.' : '')
                .' Le chargeur en est prévenu.');
    }

    public function reject(ReasonRequest $request, string $fieldRequest, RejectFieldRequest $action): RedirectResponse
    {
        return $this->run($fieldRequest, fn (FieldRequest $field) => $action->handle($field, $request->user(), $request->reason()),
            fn (FieldRequest $field) => "Demande {$field->reference} refusée. Le chargeur en est prévenu, avec le motif.");
    }

    public function complete(Request $request, string $fieldRequest, CompleteFieldRequest $action): RedirectResponse
    {
        return $this->run($fieldRequest, fn (FieldRequest $field) => $action->handle($field, $request->user()),
            fn (FieldRequest $field) => "Demande {$field->reference} réalisée. Le chargeur en est prévenu.");
    }

    /**
     * Un refus du domaine (transition impossible, camion encore au parc…) ramène à la fiche, relue, avec son message.
     *
     * @param  callable(FieldRequest): mixed  $action
     * @param  callable(FieldRequest): string  $success
     */
    private function run(string $uuid, callable $action, callable $success): RedirectResponse
    {
        $field = $this->find($uuid);
        $response = redirect()->route('admin.field.show', $field);

        try {
            $action($field);
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        Cache::forget(QueueCounts::CACHE_KEY);

        return $response->with('success', $success($field));
    }

    private function find(string $uuid): FieldRequest
    {
        return FieldQueue::withSentAt(FieldQueue::received())->where('uuid', $uuid)->firstOrFail();
    }

    /**
     * Requête filtrée (sans le statut, pour les compteurs des onglets), statut choisi et valeurs des filtres.
     *
     * @return array{0: callable(): Builder<FieldRequest>, 1: ?FieldRequestStatus, 2: array{q: string, agent: string, du: string, au: string}}
     */
    private function filters(Request $request, FieldRequestType $type): array
    {
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $status = FieldRequestStatus::tryFrom($filter('statut'));
        $status = in_array($status, FieldQueue::statuses(), true) ? $status : null;
        $term = mb_substr($filter('q'), 0, FieldQueue::SEARCH_LENGTH);
        $agent = $filter('agent');
        $user = $request->user();

        $filtered = fn () => FieldQueue::received($type)
            ->when($term !== '', fn (Builder $query) => FieldQueue::search($query, $term))
            ->when($agent !== '', fn (Builder $query) => FieldQueue::forAgent($query, $agent, $user))
            ->when(FreightRegister::day($filter('du')), fn (Builder $query, CarbonImmutable $day) => $query->where('field_requests.requested_for', '>=', $day->utc()))
            ->when(FreightRegister::day($filter('au')), fn (Builder $query, CarbonImmutable $day) => $query->where('field_requests.requested_for', '<', $day->addDay()->utc()));

        return [$filtered, $status, ['q' => $term, 'agent' => $agent, 'du' => $filter('du'), 'au' => $filter('au')]];
    }

    /**
     * Champs de `details` affichés et exportés, avec les libellés des formulaires du chargeur (la date souhaitée est à part).
     *
     * @return array<string, string>
     */
    private function labels(FieldRequestType $type): array
    {
        $keys = match ($type) {
            FieldRequestType::Parking => ['parking_uuid', 'trucks_count', 'plates'],
            FieldRequestType::BondedWarehouse => ['goods', 'weight_t', 'volume_m3', 'duration'],
            FieldRequestType::Transit => ['declaration_number', 'from_location', 'to_warehouse', 'containers_count'],
            FieldRequestType::Escort => ['from', 'to', 'vehicles_count', 'goods'],
        };

        return collect($keys)->mapWithKeys(fn (string $key) => [$key => __("portail.field.labels.{$type->value}.{$key}")])->all();
    }

    /** @param  array<int, string>  $parkings  id => nom */
    private function exportValue(FieldRequest $field, string $key, array $parkings): string
    {
        $value = $field->details[$key === 'parking_uuid' ? 'parking_id' : $key] ?? null;

        return match (true) {
            $value === null => '',
            $key === 'parking_uuid' => $parkings[$value] ?? '',
            $key === 'plates' => implode(', ', (array) $value),
            $key === 'duration' => WarehouseDuration::tryFrom((string) $value)?->label() ?? '',
            in_array($key, ['weight_t', 'volume_m3'], true) => FieldQueue::number($value),
            default => (string) $value,
        };
    }

    /** Ce que CompleteFieldRequest refuserait, dit avant le clic. L'action refait toujours le contrôle. */
    private function blocker(FieldRequest $field): ?string
    {
        if ($field->status !== FieldRequestStatus::Confirmed) {
            return null;
        }

        return match ($field->type) {
            FieldRequestType::Parking => $field->parkingStays->contains(fn ($stay) => $stay->isOpen()) ? __('domain.field_request_trucks_inside') : null,
            FieldRequestType::BondedWarehouse => $field->warehouseLots->contains(fn (WarehouseLot $lot) => ! $lot->isReleased()) ? __('domain.field_request_lots_in_stock') : null,
            FieldRequestType::Escort => 'La demande sera réalisée à la fin de la mission d’escorte.',
            FieldRequestType::Transit => null,
        };
    }

    /** @return list<RecordAction> */
    private function decisions(FieldRequest $field, ?User $colleague, ?string $blocker): array
    {
        $help = 'Ce texte est envoyé par e-mail et dans le portail au chargeur, et reste visible dans sa demande. N’y mettez aucune note interne.';
        $warning = $colleague ? "Cette demande est confiée à {$colleague->name}. Vous pouvez décider à sa place." : null;
        $escort = $field->type === FieldRequestType::Escort;

        return [
            RecordAction::transition('take', 'Prendre en charge', route('admin.field.take', $field), $field, 'take', FieldRequestStatus::InReview,
                warning: $colleague ? "Cette demande est confiée à {$colleague->name}. Si vous continuez, elle vous sera confiée." : null),
            RecordAction::transition('confirm', 'Confirmer la demande', route('admin.field.confirm', $field), $field, 'confirm', FieldRequestStatus::Confirmed, 'success',
                confirm: 'Le chargeur est prévenu de la confirmation, avec le montant s’il y en a un. Aucun tarif n’est calculé ni proposé : les tarifs restent [à fournir] par l’OIC.'
                    .($escort ? ' La mission d’escorte est créée, au départ souhaité, et le convoi lié reçoit son escorte.' : ''),
                warning: $warning, form: $escort ? 'admin.field.partials.confirm-escort-fields' : 'admin.field.partials.confirm-fields'),
            RecordAction::transition('reject', 'Refuser la demande', route('admin.field.reject', $field), $field, 'reject', FieldRequestStatus::Rejected, 'error', reason: true,
                confirm: 'Le refus est définitif pour cette demande.', reasonHelp: $help, warning: $warning),
            ...$escort || $blocker !== null ? [] : [
                RecordAction::transition('complete', 'Déclarer réalisée', route('admin.field.complete', $field), $field, 'complete', FieldRequestStatus::Done, 'success',
                    confirm: 'La prestation est terminée. Le chargeur en est prévenu ; la demande ne pourra plus être annulée.', warning: $warning),
            ],
        ];
    }

    /** @return list<RecordAction> */
    private function assignment(FieldRequest $field, User $user): array
    {
        if (! in_array($field->status, FieldRequest::OPEN, true)) {
            return [];
        }

        $officers = AssignFieldRequest::officers()
            ->when($field->assigned_to, fn (Builder $query, int $current) => $query->whereKeyNot($current))
            ->orderBy('name')->get(['id', 'uuid', 'name'])
            ->mapWithKeys(fn (User $officer) => [$officer->uuid => $officer->name.($officer->is($user) ? ' (vous)' : '')])->all();

        return $officers === [] ? [] : [
            RecordAction::permitted('assign', $field->assigned_to ? 'Confier à un autre agent' : 'Confier à un agent', route('admin.field.assign', $field), $field, 'assign',
                confirm: 'Le statut de la demande ne change pas. Le portail ne prévient pas l’agent : il trouvera la demande dans « Mes dossiers assignés ».',
                form: 'admin.bsc.agent-field', formData: ['officers' => $officers]),
        ];
    }

    /**
     * Départ et fin de la mission d'escorte, selon son statut. UpdateEscortMission a son formulaire sur la fiche.
     *
     * @return list<RecordAction>
     */
    private function missionActions(FieldRequest $field): array
    {
        $mission = $field->escortMission;

        if ($field->status !== FieldRequestStatus::Confirmed) {
            return [];
        }

        return array_values(array_filter([
            $mission->status->canTransitionTo(EscortMissionStatus::InProgress)
                ? RecordAction::permitted('mission-start', 'Enregistrer le départ', route('admin.field.mission.start', $field), $field, 'manageMission', 'primary',
                    confirm: 'La mission passe « '.EscortMissionStatus::InProgress->label().' ». Le chargeur ne peut plus annuler sa demande.')
                : null,
            $mission->status->canTransitionTo(EscortMissionStatus::Done)
                ? RecordAction::permitted('mission-finish', 'Terminer la mission', route('admin.field.mission.finish', $field), $field, 'manageMission', 'success',
                    confirm: 'La mission est terminée et la demande d’escorte réalisée. Le chargeur en est prévenu, sans le rapport.',
                    form: 'admin.field.partials.report-field')
                : null,
        ]));
    }

    /** @return array<string, RecordAction> uuid du lot => sortie fractionnée */
    private function lotActions(FieldRequest $field): array
    {
        if ($field->type !== FieldRequestType::BondedWarehouse || $field->status !== FieldRequestStatus::Confirmed) {
            return [];
        }

        return $field->warehouseLots->reject(fn (WarehouseLot $lot) => $lot->isReleased())
            ->mapWithKeys(fn (WarehouseLot $lot) => [$lot->uuid => RecordAction::permitted("release-{$lot->uuid}", 'Enregistrer une sortie', route('admin.field.lots.release', [$field, $lot->uuid]), $field, 'manageLots', 'primary',
                confirm: "Lot « {$lot->description} ». Laissez le poids et le volume vides s’ils ne sont pas connus.",
                form: 'admin.field.partials.release-fields', formData: ['lot' => $lot])])
            ->all();
    }

    /**
     * Libellé de l'objet de chaque événement : désignation du lot, nom du parc.
     *
     * @param  array<int, ActivityLog>  $events
     * @return array<int, string> id de l'événement => libellé
     */
    private function eventSubjects(FieldRequest $field, array $events): array
    {
        $lots = $field->warehouseLots->pluck('description', 'id');
        $parkingIds = collect($events)->where('subject_type', 'parking')->pluck('subject_id')->unique();
        $parkings = $parkingIds->isEmpty() ? collect() : Parking::query()->withTrashed()->whereKey($parkingIds)->pluck('name', 'id');

        return collect($events)->mapWithKeys(fn (ActivityLog $event) => [$event->id => match ($event->subject_type) {
            'warehouse_lot' => $lots[$event->subject_id] ?? null,
            'parking' => $parkings[$event->subject_id] ?? null,
            default => null,
        }])->filter()->all();
    }
}
