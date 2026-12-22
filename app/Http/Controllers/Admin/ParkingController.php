<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Field\CheckInTruck;
use App\Actions\Field\CheckOutTruck;
use App\Actions\Field\SaveParking;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\ParkingSite;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CheckInTruckRequest;
use App\Http\Requests\Admin\SaveParkingRequest;
use App\Models\FieldRequest;
use App\Models\Parking;
use App\Models\ParkingStay;
use App\Support\Admin\CsvExport;
use App\Support\Admin\FieldQueue;
use App\Support\DisplayDate;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Parcs de stationnement (SaveParking), entrées et sorties des camions (CheckInTruck, CheckOutTruck), qui mettent à jour
 * l'occupation. Capacités et horaires restent vides tant que l'OIC ne les a pas fournis.
 */
class ParkingController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): View
    {
        $parkings = Parking::query()->orderByDesc('is_active')->orderBy('name')->orderBy('id')->get();

        return view('admin.field.parkings.index', [
            'parkings' => $parkings,
            'today' => $this->confirmedToday()->get()
                ->countBy(fn (FieldRequest $request) => $request->details['parking_id'] ?? 0)->all(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('manage', Parking::class);

        return view('admin.field.parkings.form', ['parking' => null, 'sites' => ParkingSite::options()]);
    }

    public function store(SaveParkingRequest $request, SaveParking $action): RedirectResponse
    {
        $parking = $action->handle(null, $request->user(), $request->validated());

        return redirect()->route('admin.parking.sites.show', $parking)->with('success', "Parc « {$parking->name} » créé.");
    }

    public function edit(string $parking): View
    {
        $parking = $this->find($parking);
        Gate::authorize('manage', $parking);

        return view('admin.field.parkings.form', ['parking' => $parking, 'sites' => ParkingSite::options()]);
    }

    public function update(SaveParkingRequest $request, string $parking, SaveParking $action): RedirectResponse
    {
        $parking = $action->handle($this->find($parking), $request->user(), $request->validated());

        return redirect()->route('admin.parking.sites.show', $parking)->with('success', "Parc « {$parking->name} » enregistré.");
    }

    /** Occupation, entrée d'un camion, camions présents, réservations du jour et historique. */
    public function show(string $parking): View
    {
        $parking = $this->find($parking);

        return view('admin.field.parkings.show', [
            'parking' => $parking,
            'inside' => $parking->openStays()->with(['fieldRequest', 'agent'])->orderBy('checked_in_at')->orderBy('id')->get(),
            'today' => $this->confirmedToday()->where('details->parking_id', $parking->getKey())->with('organization')->orderBy('requested_for')->get(),
            'reservations' => $this->reservations($parking),
            'history' => $parking->stays()->whereNotNull('checked_out_at')->with(['fieldRequest', 'agent', 'checkedOutBy'])
                ->latest('checked_out_at')->latest('id')->paginate(self::PER_PAGE, pageName: 'historique'),
        ]);
    }

    /** Historique complet des passages du parc. */
    public function export(string $parking): StreamedResponse
    {
        $parking = $this->find($parking);
        $date = fn ($at) => DisplayDate::format($at, 'DD/MM/YYYY HH:mm');

        return CsvExport::download('parc-passages', ['Parc', 'Immatriculation', 'Réservation', 'Entrée', 'Entrée saisie par', 'Sortie', 'Sortie saisie par'],
            $parking->stays()->with(['fieldRequest', 'agent', 'checkedOutBy'])->orderBy('checked_in_at')->orderBy('id')->lazy(200)
                ->map(fn (ParkingStay $stay) => [
                    $parking->name, $stay->plate, $stay->fieldRequest?->reference, $date($stay->checked_in_at), $stay->agent?->name,
                    $date($stay->checked_out_at), $stay->checkedOutBy?->name,
                ]));
    }

    /** Depuis la page du parc ou la fiche d'une réservation : retour à la page d'où vient l'agent. */
    public function checkIn(CheckInTruckRequest $request, string $parking, CheckInTruck $action): RedirectResponse
    {
        $parking = $this->find($parking);
        $reservation = $request->reservation();
        $field = $reservation === null ? null : FieldQueue::received(FieldRequestType::Parking)->where('uuid', $reservation)->first();
        $response = $field && $request->input('return') === 'demande'
            ? redirect()->route('admin.field.show', $field)->withFragment('passages')
            : redirect()->route('admin.parking.sites.show', $parking);

        if ($reservation !== null && $field === null) {
            throw ValidationException::withMessages(['field_request' => __('domain.parking_request_invalid')])->errorBag('checkin');
        }

        try {
            $stay = $action->handle($parking, $request->user(), $request->plate(), $field);
        } catch (ValidationException $e) {
            throw $e->errorBag('checkin');
        } catch (PortailException $e) {
            return $response->withInput()->with('error', $e->getMessage());
        }

        return $response->with('success', "Entrée du camion {$stay->plate} enregistrée au parc « {$parking->name} ».");
    }

    public function checkOut(Request $request, string $stay, CheckOutTruck $action): RedirectResponse
    {
        $stay = ParkingStay::query()->where('uuid', $stay)->with(['parking' => fn ($query) => $query->withTrashed(), 'fieldRequest'])->firstOrFail();
        $response = $stay->fieldRequest && $request->input('return') === 'demande'
            ? redirect()->route('admin.field.show', $stay->fieldRequest)->withFragment('passages')
            : redirect()->route('admin.parking.sites.show', $stay->parking);

        try {
            $action->handle($stay, $request->user());
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        return $response->with('success', "Sortie du camion {$stay->plate} enregistrée.");
    }

    private function find(string $uuid): Parking
    {
        return Parking::query()->where('uuid', $uuid)->firstOrFail();
    }

    /**
     * Réservations confirmées pour aujourd'hui, heure d'Abidjan.
     *
     * @return Builder<FieldRequest>
     */
    private function confirmedToday(): Builder
    {
        $today = now(config('portail.timezone'));

        return FieldQueue::received(FieldRequestType::Parking)->where('status', FieldRequestStatus::Confirmed)
            ->whereBetween('requested_for', [$today->copy()->startOfDay()->utc(), $today->copy()->endOfDay()->utc()]);
    }

    /**
     * Réservations confirmées de ce parc, au choix de l'entrée d'un camion.
     *
     * @return Collection<string, string> uuid => libellé
     */
    private function reservations(Parking $parking): Collection
    {
        return FieldQueue::received(FieldRequestType::Parking)->where('status', FieldRequestStatus::Confirmed)
            ->where('details->parking_id', $parking->getKey())->with('organization')->orderBy('requested_for')->orderBy('id')->get()
            ->mapWithKeys(fn (FieldRequest $request) => [$request->uuid => $request->reference.' — '.$request->organization->legal_name
                .($request->requested_for ? ' — '.DisplayDate::format($request->requested_for, 'DD/MM/YYYY') : '')]);
    }
}
