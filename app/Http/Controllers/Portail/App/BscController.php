<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Bsc\CancelBscRequest;
use App\Actions\Bsc\CreateBscDraft;
use App\Actions\Bsc\DuplicateBscRequest;
use App\Actions\Bsc\SubmitBscRequest;
use App\Actions\Bsc\UpdateBscDraft;
use App\Actions\Payment\StartPayment;
use App\Enums\BscStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\BscScreen;
use App\Http\Controllers\Portail\Support\UploadLimit;
use App\Http\Requests\Portail\Bsc\SaveBscStepRequest;
use App\Models\BscRequest;
use App\Services\Payment\FakePaymentGateway;
use App\Support\Bsc\BscAbilities;
use App\Support\Bsc\RequiredDocuments;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;

/** BSC de l'espace chargeur (App-Documents.dc.html). Routes d'un dossier : `can:view,bsc` répond 404 hors de la structure. */
class BscController extends Controller
{
    /** Filtre de la liste (`?statut=`) => statuts. */
    public const FILTERS = [
        'en-traitement' => [BscStatus::Submitted, BscStatus::InReview, BscStatus::Incomplete, BscStatus::AwaitingPayment],
        'a-completer' => [BscStatus::Incomplete],
        'a-payer' => [BscStatus::AwaitingPayment],
        'valides' => [BscStatus::Validated],
        'brouillons' => [BscStatus::Draft],
        'clos' => [BscStatus::Rejected, BscStatus::Cancelled],
    ];

    private const PER_PAGE = 15;

    public function __construct(private BscScreen $screen) {}

    public function index(Request $request): View|RedirectResponse
    {
        $filter = $request->query('statut');
        abort_unless($filter === null || (is_string($filter) && isset(self::FILTERS[$filter])), 404);

        $search = $request->query('recherche');
        $search = is_string($search) ? Str::limit(trim(mb_scrub($search)), 100, '') : '';

        $organization = $request->user()->currentOrganization();
        $query = $organization->bscRequests()->with(['organization', 'documents']);

        if ($filter !== null) {
            $query->whereIn('status', self::FILTERS[$filter]);
        }

        $list = $this->search($query, $search)->latest()->latest('id')->paginate(self::PER_PAGE)
            ->appends(array_filter(['statut' => $filter, 'recherche' => $search]));

        if ($list->isEmpty() && $list->currentPage() > 1) {
            return redirect($list->url($list->lastPage()));
        }

        return view('portail.app.documents.bsc-index', [
            'organization' => $organization, 'list' => $list, 'filter' => $filter, 'search' => $search, 'screen' => $this->screen,
        ]);
    }

    /** Page seule : le brouillon naît au premier enregistrement. */
    public function create(Request $request): View|RedirectResponse
    {
        return $request->user()->can('draft', $request->user()->currentOrganization())
            ? $this->form($request, new BscRequest, 1)
            : to_route('app.bsc.index'); // la liste explique pourquoi
    }

    /** Un même formulaire renvoyé (double clic, retour arrière) met à jour le brouillon déjà créé. */
    public function store(SaveBscStepRequest $request, CreateBscDraft $create, UpdateBscDraft $update): RedirectResponse
    {
        $key = $request->validate(['cle' => ['nullable', 'uuid']])['cle'] ?? null;
        $bsc = $create->handle($request->user()->currentOrganization(), $request->user(), [...$request->validated(), 'client_uuid' => $key]);

        if (! $bsc->wasRecentlyCreated) {
            $update->handle($bsc, $request->user(), $request->validated());
        }

        return $this->afterSave($request, $bsc);
    }

    public function step(Request $request, BscRequest $bsc, int $step): View|RedirectResponse
    {
        if (BscAbilities::for($request->user(), $bsc)['can_edit']) {
            return $this->form($request, $bsc->load(['organization', 'documents']), $step);
        }

        // Le message d'une action refusée juste avant reste affiché ; sinon, le statut explique la redirection.
        $request->session()->reflash();

        return $bsc->isEditable() || $request->session()->has('error')
            ? to_route('app.bsc.show', $bsc)
            : to_route('app.bsc.show', $bsc)->with('info', __('domain.bsc_not_editable', ['status' => $bsc->status->label()]));
    }

    public function update(SaveBscStepRequest $request, BscRequest $bsc, UpdateBscDraft $update): RedirectResponse
    {
        return $this->afterSave($request, $update->handle($bsc, $request->user(), $request->validated()));
    }

    public function show(Request $request, BscRequest $bsc): View
    {
        $bsc->load(['organization', 'documents', 'latestPayment', 'statusHistories.user']);
        $payment = $bsc->latestPayment;
        $can = BscAbilities::for($request->user(), $bsc);
        $explainsBlock = in_array($bsc->status, [BscStatus::Draft, BscStatus::Incomplete, BscStatus::AwaitingPayment], true)
            || ($bsc->status === BscStatus::Rejected && ! $can['can_duplicate']);

        return view('portail.app.documents.bsc-show', [
            'bsc' => $bsc,
            'screen' => $this->screen,
            'can' => $can,
            'pdfReady' => $this->screen->pdfReady($request->user(), $bsc),
            'payment' => $payment,
            'simulated' => $payment?->status === PaymentStatus::Pending && $payment->provider === FakePaymentGateway::NAME,
            'blockers' => $explainsBlock ? $this->screen->blockers($request->user(), $bsc) : [],
        ]);
    }

    public function submit(Request $request, BscRequest $bsc, SubmitBscRequest $submit): RedirectResponse
    {
        $submit->handle($bsc, $request->user());

        return to_route('app.bsc.show', $bsc)->with('success', __('portail.bsc.flash.submitted'));
    }

    public function cancel(Request $request, BscRequest $bsc, CancelBscRequest $cancel): RedirectResponse
    {
        $cancel->handle($bsc, $request->user());

        return to_route('app.bsc.show', $bsc)->with('success', __('portail.bsc.flash.cancelled'));
    }

    /** Refait une demande refusée. Un formulaire renvoyé ramène à la copie déjà créée, qui a pu avancer depuis. */
    public function duplicate(Request $request, BscRequest $bsc, DuplicateBscRequest $duplicate): RedirectResponse
    {
        $key = $request->validate(['cle' => ['required', 'uuid']])['cle'];
        $draft = $duplicate->handle($bsc, $request->user(), $key);
        $names = ['source' => $bsc->reference, 'reference' => $draft->reference];

        return match (true) {
            $draft->wasRecentlyCreated => to_route('app.bsc.step', [$draft, 1])->with('success', __('portail.bsc.flash.duplicated', $names)),
            $draft->isEditable() => to_route('app.bsc.step', [$draft, 1])->with('info', __('portail.bsc.flash.already_duplicated', $names)),
            default => to_route('app.bsc.show', $draft)->with('info', __('portail.bsc.flash.duplicate_closed', $names)),
        };
    }

    /** Ouvre la page du prestataire. Le prestataire simulé n'en a pas : le dossier l'explique. */
    public function pay(Request $request, BscRequest $bsc, StartPayment $start): RedirectResponse
    {
        $key = $request->validate(['cle' => ['required', 'uuid']])['cle'];
        $payment = $start->handle($bsc, $request->user(), $key);

        return $payment->provider === FakePaymentGateway::NAME
            ? redirect(route('app.bsc.show', $bsc).'#paiement')
            : redirect()->away($payment->checkout_url);
    }

    private function form(Request $request, BscRequest $bsc, int $step): View
    {
        $required = app(RequiredDocuments::class);
        $missing = $bsc->exists ? $this->screen->missing($bsc) : [];

        // Envoi trop lourd pour PHP, refusé avant l'ouverture de la session (PortailServiceProvider).
        if ($step === 3 && $request->query('fichier') === 'trop-lourd' && ! $request->session()->has('errors')) {
            ViewFacade::share('errors', (new ViewErrorBag)->put('default', new MessageBag([
                'file' => __('portail.bsc.errors.file_too_large', ['limit' => UploadLimit::label()]),
            ])));
        }

        return view('portail.app.documents.bsc-step', [
            'bsc' => $bsc,
            'step' => $step,
            'screen' => $this->screen,
            'missing' => $missing,
            'done' => $bsc->exists ? array_values(array_diff([1, 2, 3], array_keys($missing))) : [],
            'requiredKinds' => $required->kinds(),
            'missingKinds' => $bsc->exists ? $required->missing($bsc) : [],
            'unspecified' => $required->unspecified(),
            'blockers' => $bsc->exists ? $this->screen->blockers($request->user(), $bsc) : [],
        ]);
    }

    private function afterSave(SaveBscStepRequest $request, BscRequest $bsc): RedirectResponse
    {
        $response = to_route('app.bsc.step', [$bsc, $request->targetStep()]);

        return $request->input('suite') === SaveBscStepRequest::NEXT ? $response : $response->with('success', __('portail.bsc.flash.saved'));
    }

    /** Chaque mot doit figurer dans la référence, le connaissement, le navire, la marchandise ou un port. */
    private function search(Builder $query, string $search): Builder
    {
        foreach (array_slice(preg_split('/[\s→·,]+/u', $search, -1, PREG_SPLIT_NO_EMPTY), 0, 10) as $word) {
            $ports = array_keys(array_filter(__('portail.ports'), fn (string $name) => Str::contains($name, $word, ignoreCase: true)));
            // Caractères spéciaux de LIKE et apostrophes : « un caractère ». Variantes : SQLite ignore la casse des accents.
            $word = str_replace(['%', "'", '’', '\\'], '_', $word);

            $query->where(function (Builder $query) use ($word, $ports) {
                foreach (['reference', 'bill_of_lading', 'vessel_name', 'goods_description', 'port_of_loading', 'port_of_discharge'] as $column) {
                    foreach (array_unique([$word, Str::lower($word), Str::ucfirst(Str::lower($word))]) as $variant) {
                        $query->orWhereLike($column, "%{$variant}%");
                    }
                }

                $query->orWhereIn('port_of_loading', $ports)->orWhereIn('port_of_discharge', $ports);
            });
        }

        return $query;
    }
}
