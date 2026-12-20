<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Dut\CancelDutDocument;
use App\Actions\Dut\CreateDutDraft;
use App\Actions\Dut\IssueDutDocument;
use App\Actions\Dut\MarkDutDelivered;
use App\Actions\Dut\MarkDutInTransit;
use App\Actions\Dut\UpdateDutDraft;
use App\Enums\DutStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\DutScreen;
use App\Http\Requests\Portail\Dut\SaveDutRequest;
use App\Models\DutDocument;
use App\Support\Dut\DutAbilities;
use App\Support\Files\PrivateFile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** DUT de l'espace chargeur (App-Documents.dc.html). Routes d'un dossier : `can:view,dut` répond 404 hors de la structure. */
class DutController extends Controller
{
    /** Filtre de la liste (`?statut=`) => statut. */
    public const FILTERS = [
        'emis' => DutStatus::Issued,
        'en-transit' => DutStatus::InTransit,
        'livres' => DutStatus::Delivered,
        'brouillons' => DutStatus::Draft,
        'annules' => DutStatus::Cancelled,
    ];

    private const PER_PAGE = 15;

    public function __construct(private DutScreen $screen) {}

    public function index(Request $request): View|RedirectResponse
    {
        $filter = $request->query('statut');
        abort_unless($filter === null || (is_string($filter) && isset(self::FILTERS[$filter])), 404);

        $search = $request->query('recherche');
        $search = is_string($search) ? Str::limit(trim(mb_scrub($search)), 100, '') : '';

        $organization = $request->user()->currentOrganization();
        $query = $organization->dutDocuments()->with('organization');

        if ($filter !== null) {
            $query->where('status', self::FILTERS[$filter]);
        }

        if ($search !== '') {
            $query->search($search);
        }

        $list = $query->latest()->latest('id')->paginate(self::PER_PAGE)
            ->appends(array_filter(['statut' => $filter, 'recherche' => $search], filled(...)));

        if ($list->isEmpty() && $list->currentPage() > 1) {
            return redirect($list->url($list->lastPage()));
        }

        return view('portail.app.documents.dut-index', [
            'organization' => $organization, 'list' => $list, 'filter' => $filter, 'search' => $search, 'screen' => $this->screen,
        ]);
    }

    /** Page seule : le brouillon naît au premier enregistrement. */
    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user()->can('draft', $request->user()->currentOrganization())) {
            return $this->form($request, new DutDocument);
        }

        $request->session()->reflash(); // refus de CheckShownOrganization

        return to_route('app.dut.index'); // la liste explique pourquoi
    }

    /** Un même formulaire renvoyé (double clic, retour arrière) met à jour le brouillon déjà créé. */
    public function store(SaveDutRequest $request, CreateDutDraft $create, UpdateDutDraft $update): RedirectResponse
    {
        $key = $request->validate(['cle' => ['nullable', 'uuid']])['cle'] ?? null;
        $dut = $create->handle($request->user()->currentOrganization(), $request->user(), [...$request->validated(), 'client_uuid' => $key]);

        if (! $dut->wasRecentlyCreated) {
            $update->handle($dut, $request->user(), $request->validated());
        }

        return $this->afterSave($request, $dut);
    }

    public function edit(Request $request, DutDocument $dut): View|RedirectResponse
    {
        return $this->unlessEditable($request, $dut) ?? $this->form($request, $dut->load(['organization', 'bscRequest']));
    }

    public function update(SaveDutRequest $request, DutDocument $dut, UpdateDutDraft $update): RedirectResponse
    {
        return $this->afterSave($request, $update->handle($dut, $request->user(), $request->validated()));
    }

    /** Récapitulatif avant l'émission. */
    public function review(Request $request, DutDocument $dut): View|RedirectResponse
    {
        return $this->unlessEditable($request, $dut) ?? view('portail.app.documents.dut-review', [
            'dut' => $dut->load(['organization', 'bscRequest']),
            'screen' => $this->screen,
            'can' => DutAbilities::for($request->user(), $dut),
            'missing' => $this->screen->missing($dut),
            'unusableBsc' => $this->screen->hasUnusableBsc($dut),
            'blockers' => $this->screen->blockers($request->user(), $dut),
        ]);
    }

    public function issue(Request $request, DutDocument $dut, IssueDutDocument $issue): RedirectResponse
    {
        $issue->handle($dut, $request->user());

        return to_route('app.dut.show', $dut)->with('success', __('portail.dut.flash.issued'));
    }

    public function show(Request $request, DutDocument $dut): View
    {
        $dut->load(['organization', 'bscRequest', 'convoy', 'statusHistories.user']);

        return view('portail.app.documents.dut-show', [
            'dut' => $dut,
            'screen' => $this->screen,
            'can' => DutAbilities::for($request->user(), $dut),
            'pdfReady' => $this->screen->pdfReady($request->user(), $dut),
            'blockers' => $this->screen->blockers($request->user(), $dut),
            'departedAt' => $dut->statusHistories->firstWhere('to', DutStatus::InTransit->value)?->created_at,
        ]);
    }

    public function depart(Request $request, DutDocument $dut, MarkDutInTransit $depart): RedirectResponse
    {
        $depart->handle($dut, $request->user());

        return to_route('app.dut.show', $dut)->with('success', __('portail.dut.flash.departed'));
    }

    public function deliver(Request $request, DutDocument $dut, MarkDutDelivered $deliver): RedirectResponse
    {
        $deliver->handle($dut, $request->user());

        return to_route('app.dut.show', $dut)->with('success', __('portail.dut.flash.delivered'));
    }

    public function cancel(Request $request, DutDocument $dut, CancelDutDocument $cancel): RedirectResponse
    {
        $cancel->handle($dut, $request->user());

        return to_route('app.dut.show', $dut)->with('success', __('portail.dut.flash.cancelled'));
    }

    /** Une adresse signée expirée ramène au dossier, où un nouveau lien est prêt. */
    public function pdf(Request $request, DutDocument $dut): StreamedResponse|RedirectResponse
    {
        abort_unless($this->screen->pdfReady($request->user(), $dut), 404);

        return $request->hasValidSignature()
            ? PrivateFile::download($dut->pdf_path, $dut->reference.'.pdf')
            : to_route('app.dut.show', $dut)->with('error', __('portail.bsc.flash.link_expired'));
    }

    private function form(Request $request, DutDocument $dut): View
    {
        $organization = $dut->exists ? $dut->organization : $request->user()->currentOrganization();

        return view('portail.app.documents.dut-form', [
            'dut' => $dut,
            'bscOptions' => $this->screen->bscOptions($organization, $dut),
            'canIssue' => $request->user()->can('submit', $organization),
        ]);
    }

    /** Le message d'une action refusée juste avant reste affiché ; sinon, le statut explique la redirection. */
    private function unlessEditable(Request $request, DutDocument $dut): ?RedirectResponse
    {
        if (DutAbilities::for($request->user(), $dut)['can_edit']) {
            return null;
        }

        $request->session()->reflash();

        return $dut->isEditable() || $request->session()->has('error')
            ? to_route('app.dut.show', $dut)
            : to_route('app.dut.show', $dut)->with('info', __('domain.dut_not_editable', ['status' => $dut->status->label()]));
    }

    private function afterSave(SaveDutRequest $request, DutDocument $dut): RedirectResponse
    {
        return $request->input('suite') === SaveDutRequest::REVIEW
            ? to_route('app.dut.review', $dut)
            : to_route('app.dut.edit', $dut)->with('success', __('portail.bsc.flash.saved'));
    }
}
