<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Field\CancelFieldRequest;
use App\Actions\Field\CreateFieldRequest;
use App\Actions\Field\SubmitFieldRequest;
use App\Actions\Field\UpdateFieldRequest;
use App\Actions\Payment\StartPayment;
use App\Enums\FieldRequestType;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\FieldScreen;
use App\Http\Controllers\Portail\Support\ShipperCounters;
use App\Http\Requests\Portail\Field\SaveFieldRequest;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\Payment;
use App\Services\Payment\FakePaymentGateway;
use App\Support\Field\FieldAbilities;
use App\Support\Files\PrivateFile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Services de terrain de l'espace chargeur (App-ServicesTerrain.dc.html) : un onglet par service (formulaire, encadrés,
 * historique des demandes de la structure), fiche et modification d'une demande. Routes d'une demande :
 * `can:view,fieldRequest` répond 404 hors de la structure. Chaque action refait ses contrôles ; une transition impossible
 * revient avec un message (bootstrap/app.php).
 */
class FieldController extends Controller
{
    /** Type dans l'URL => entrée du menu latéral. */
    public const TYPES = ['parcs' => 'parc', 'entrepot' => 'erd', 'transit' => 'transit', 'escorte' => 'esc'];

    private const PER_PAGE = 15;

    public function __construct(private FieldScreen $screen) {}

    /** Onglet d'un service : formulaire d'une nouvelle demande ; le brouillon naît au premier enregistrement. */
    public function index(Request $request, string $type = 'escorte'): View|RedirectResponse
    {
        return $this->page($request, FieldScreen::type($type), new FieldRequest, $request->user()->currentOrganization());
    }

    /** Un même formulaire renvoyé (double clic, retour arrière) reprend le brouillon déjà créé (`cle`). */
    public function store(SaveFieldRequest $request, string $type, CreateFieldRequest $create, UpdateFieldRequest $update, SubmitFieldRequest $submit): RedirectResponse
    {
        $key = $request->validate(['cle' => ['nullable', 'uuid']])['cle'] ?? null;
        $user = $request->user();
        $fieldRequest = $create->handle($user->currentOrganization(), $user, FieldScreen::type($type), [...$request->validated(), 'client_uuid' => $key]);

        if (! $fieldRequest->wasRecentlyCreated && $fieldRequest->isEditable()) {
            $update->handle($fieldRequest, $user, $request->validated());
        }

        return $this->afterSave($request, $fieldRequest, $submit);
    }

    public function show(Request $request, FieldRequest $fieldRequest): View
    {
        $fieldRequest->load([
            'organization', 'bscRequest', 'dutDocument', 'escortMission', 'latestPayment', 'statusHistories.user',
            'convoy' => fn ($query) => $query->where('convoys.organization_id', $fieldRequest->organization_id),
            'parkingStays' => fn ($query) => $query->with('parking')->latest('checked_in_at'),
            'warehouseLots' => fn ($query) => $query->orderBy('entered_at')->orderBy('id'),
        ]);
        $payment = $fieldRequest->latestPayment;
        $can = FieldAbilities::for($request->user(), $fieldRequest);

        return view('portail.app.field.show', [
            'fieldRequest' => $fieldRequest,
            'menu' => ShipperCounters::menuKey($fieldRequest->type),
            'screen' => $this->screen,
            'can' => $can,
            'payment' => $payment,
            'isPaid' => in_array($payment?->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true),
            'receipt' => $this->receiptUrl($fieldRequest, $payment),
            'simulated' => $payment?->status === PaymentStatus::Pending && $payment->provider === FakePaymentGateway::NAME,
            'missing' => $fieldRequest->isEditable() ? $this->screen->missing($fieldRequest) : [],
            'blockers' => $fieldRequest->isEditable() || $fieldRequest->amountDue() !== null
                ? $this->screen->blockers($request->user(), $fieldRequest->organization)
                : [],
        ]);
    }

    public function edit(Request $request, FieldRequest $fieldRequest): View|RedirectResponse
    {
        return $this->unlessEditable($request, $fieldRequest)
            ?? $this->page($request, $fieldRequest->type, $fieldRequest->load(['organization', 'bscRequest', 'dutDocument', 'convoy']), $fieldRequest->organization);
    }

    public function update(SaveFieldRequest $request, FieldRequest $fieldRequest, UpdateFieldRequest $update, SubmitFieldRequest $submit): RedirectResponse
    {
        return $this->afterSave($request, $update->handle($fieldRequest, $request->user(), $request->validated()), $submit);
    }

    /** Envoi depuis la fiche : ce qui manque se complète sur la page de modification. */
    public function submit(Request $request, FieldRequest $fieldRequest, SubmitFieldRequest $submit): RedirectResponse
    {
        try {
            $submit->handle($fieldRequest, $request->user());
        } catch (ValidationException $e) {
            return to_route('app.field.edit', $fieldRequest)->withErrors($e->errors());
        }

        return to_route('app.field.show', $fieldRequest)->with('success', __('portail.field.flash.submitted'));
    }

    public function cancel(Request $request, FieldRequest $fieldRequest, CancelFieldRequest $cancel): RedirectResponse
    {
        $cancel->handle($fieldRequest, $request->user());

        return to_route('app.field.show', $fieldRequest)->with('success', __('portail.field.flash.cancelled'));
    }

    public function pay(Request $request, FieldRequest $fieldRequest, StartPayment $start): RedirectResponse
    {
        $key = $request->validate(['cle' => ['required', 'uuid']])['cle'];
        $payment = $start->handle($fieldRequest, $request->user(), $key);

        return $payment->provider === FakePaymentGateway::NAME
            ? redirect(route('app.field.show', $fieldRequest).'#paiement')
            : redirect()->away($payment->checkout_url);
    }

    /** Adresse signée (receiptUrl) ; expirée, elle ramène à la fiche, où un nouveau lien est prêt. */
    public function receipt(Request $request, FieldRequest $fieldRequest, Payment $payment): StreamedResponse|RedirectResponse
    {
        Gate::authorize('view', $payment);
        abort_unless(PrivateFile::exists($payment->receipt_path), 404);

        return $request->hasValidSignature()
            ? PrivateFile::download($payment->receipt_path, 'recu-'.$fieldRequest->reference.'.pdf')
            : to_route('app.field.show', $fieldRequest)->with('error', __('portail.bsc.flash.link_expired'));
    }

    /** Formulaire d'un service (nouvelle demande ou brouillon), encadrés et historique de la structure active. */
    private function page(Request $request, FieldRequestType $type, FieldRequest $fieldRequest, Organization $organization): View|RedirectResponse
    {
        $user = $request->user();
        $current = $user->currentOrganization();
        $list = $current->fieldRequests()
            ->with(['convoy' => fn ($query) => $query->where('convoys.organization_id', $current->id)])
            ->latest()->latest('id')->paginate(self::PER_PAGE);

        if ($list->isEmpty() && $list->currentPage() > 1) {
            return redirect($list->url($list->lastPage()));
        }

        FieldRequest::loadParkings($list->getCollection());

        return view('portail.app.field.index', [
            'type' => $type,
            'segment' => $type->segment(),
            'types' => self::TYPES,
            'fieldRequest' => $fieldRequest,
            'organization' => $organization,
            'inputs' => $this->screen->form($type, $organization, $fieldRequest),
            'values' => $this->screen->values($fieldRequest),
            'side' => $this->screen->side($type, $organization),
            'canDraft' => $user->can('draft', $organization),
            'canSubmit' => $user->can('submit', $organization),
            'blockers' => $this->screen->blockers($user, $organization),
            'list' => $list,
        ]);
    }

    /** Le message d'une action refusée juste avant reste affiché ; sinon, le statut explique la redirection. */
    private function unlessEditable(Request $request, FieldRequest $fieldRequest): ?RedirectResponse
    {
        if (FieldAbilities::for($request->user(), $fieldRequest)['can_edit']) {
            return null;
        }

        $request->session()->reflash();

        return $fieldRequest->isEditable() || $request->session()->has('error')
            ? to_route('app.field.show', $fieldRequest)
            : to_route('app.field.show', $fieldRequest)->with('info', __('domain.field_request_not_editable', ['status' => $fieldRequest->status->label()]));
    }

    private function afterSave(SaveFieldRequest $request, FieldRequest $fieldRequest, SubmitFieldRequest $submit): RedirectResponse
    {
        if (! $request->submitting()) {
            return $fieldRequest->isEditable()
                ? to_route('app.field.edit', $fieldRequest)->with('success', __('portail.bsc.flash.saved'))
                : to_route('app.field.show', $fieldRequest);
        }

        if (! $fieldRequest->isEditable()) {
            return to_route('app.field.show', $fieldRequest); // déjà envoyée par un premier envoi
        }

        try {
            $submit->handle($fieldRequest, $request->user());
        } catch (ValidationException $e) {
            // Le brouillon est enregistré : la page de modification montre ce qui reste à corriger.
            return to_route('app.field.edit', $fieldRequest)->withErrors($e->errors());
        }

        return to_route('app.field.show', $fieldRequest)->with('success', __('portail.field.flash.submitted'));
    }

    private function receiptUrl(FieldRequest $fieldRequest, ?Payment $payment): ?string
    {
        return $payment && in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true) && PrivateFile::exists($payment->receipt_path)
            ? URL::temporarySignedRoute('app.field.receipt', now()->addMinutes(PrivateFile::LINK_MINUTES), ['fieldRequest' => $fieldRequest, 'payment' => $payment])
            : null;
    }
}
