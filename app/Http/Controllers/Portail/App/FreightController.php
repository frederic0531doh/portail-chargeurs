<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Freight\CancelFreightOffer;
use App\Actions\Freight\CloseFreightOffer;
use App\Actions\Freight\CreateFreightOffer;
use App\Actions\Freight\PublishFreightOffer;
use App\Actions\Freight\UpdateFreightOffer;
use App\Enums\FreightProposalStatus;
use App\Enums\TruckType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\Figure;
use App\Http\Controllers\Portail\Support\FreightScreen;
use App\Http\Requests\Portail\Freight\SaveFreightOfferRequest;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use App\Models\FreightProposal;
use App\Models\Organization;
use App\Support\Freight\FreightAbilities;
use App\Support\Freight\FreightContacts;
use App\Support\Freight\FreightOfferFields;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Bourse de Fret de l'espace chargeur (App-BourseFret.dc.html) : place de marché des offres, camions disponibles,
 * publications de la structure, et fiche d'une offre. Routes d'une offre : `can:view,offer` répond 404 à qui ne peut pas
 * la lire. Chaque action refait ses contrôles ; une transition impossible revient avec un message (bootstrap/app.php).
 */
class FreightController extends Controller
{
    public const TABS = ['offres', 'camions', 'publications'];

    private const PER_PAGE = 15;

    /** Filtres de la barre (`?origine=…`), par onglet. */
    private const FILTERS = [
        'offres' => ['origine', 'destination', 'marchandise', 'date'],
        'camions' => ['origine', 'destination', 'camion', 'date'],
        'publications' => [],
    ];

    public function __construct(private FreightScreen $screen) {}

    public function index(Request $request): View|RedirectResponse
    {
        $tab = $request->query('onglet', self::TABS[0]);
        abort_unless(is_string($tab) && in_array($tab, self::TABS, true), 404);

        $user = $request->user();
        $organization = $user->currentOrganization();
        $filters = $this->filters($request, $tab);

        $data = match ($tab) {
            'offres' => $this->offers($organization, $filters),
            'camions' => $this->capacities($filters),
            'publications' => $this->publications($organization),
        };

        foreach ($data['pages'] ?? [] as $paginator) {
            if ($paginator->isEmpty() && $paginator->currentPage() > 1) {
                return redirect($paginator->url($paginator->lastPage()));
            }
        }

        return view('portail.app.freight.index', [
            ...$data,
            'tab' => $tab,
            'tabs' => self::TABS,
            'filters' => $filters,
            'organization' => $organization,
            'aside' => $tab === 'camions' && $user->can('offerTransport', $organization) ? 'capacity' : 'offer',
            'notice' => $this->screen->publishNotice($user, $organization),
            'screen' => $this->screen,
        ]);
    }

    /** Formulaire complet d'une offre ; le brouillon naît au premier enregistrement. */
    public function create(Request $request): View|RedirectResponse
    {
        $organization = $request->user()->currentOrganization();

        if ($request->user()->cannot('draft', $organization)) {
            $request->session()->reflash(); // refus de CheckShownOrganization

            return to_route('app.freight.index'); // la page explique pourquoi
        }

        return $this->form($request, new FreightOffer, $organization);
    }

    /** Un même formulaire renvoyé (double clic, retour arrière) reprend le brouillon déjà créé (`cle`). */
    public function store(SaveFreightOfferRequest $request, CreateFreightOffer $create, UpdateFreightOffer $update, PublishFreightOffer $publish): RedirectResponse
    {
        $key = $request->validate(['cle' => ['nullable', 'uuid']])['cle'] ?? null;
        $offer = $create->handle($request->user()->currentOrganization(), $request->user(), [...$request->validated(), 'client_uuid' => $key]);

        if (! $offer->wasRecentlyCreated && $offer->isEditable()) {
            $update->handle($offer, $request->user(), $request->validated());
        }

        return $this->afterSave($request, $offer, $publish);
    }

    public function show(Request $request, FreightOffer $offer): View
    {
        $user = $request->user();
        $offer->load(['organization', 'awardedProposal'])
            ->loadCount(['proposals' => fn (Builder $proposals) => $proposals->where('status', '!=', FreightProposalStatus::Withdrawn)]);
        $can = FreightAbilities::offer($user, $offer);

        // Toutes les propositions pour la structure de l'offre ; pour un transporteur, celles de ses structures.
        $proposals = $offer->proposals()->with('organization')->latest('id')
            ->when(! $can['can_view_proposals'], fn (Builder $query) => $query->whereIn('organization_id', $user->organizations->modelKeys()))
            ->get()->each(fn (FreightProposal $proposal) => $proposal->setRelation('offer', $offer));

        return view('portail.app.freight.show', [
            'offer' => $offer,
            'can' => $can,
            'proposals' => $proposals,
            'proposalAbilities' => $proposals->mapWithKeys(fn (FreightProposal $proposal) => [$proposal->uuid => FreightAbilities::proposal($user, $proposal)]),
            'contactsVisible' => FreightContacts::visibleTo($user),
            'shipperContacts' => $can['can_view_proposals'] ? null : FreightContacts::for($user, $offer->organization),
            'proposeBlocker' => $can['can_propose'] ? null : $this->screen->proposeBlocker($user, $offer),
            'missing' => $offer->isEditable() ? FreightOfferFields::missing($offer) : [],
            'screen' => $this->screen,
        ]);
    }

    public function edit(Request $request, FreightOffer $offer): View|RedirectResponse
    {
        if (! FreightAbilities::offer($request->user(), $offer)['can_edit']) {
            $request->session()->reflash();

            return to_route('app.freight.offers.show', $offer);
        }

        return $this->form($request, $offer->load('organization'), $offer->organization);
    }

    public function update(SaveFreightOfferRequest $request, FreightOffer $offer, UpdateFreightOffer $update, PublishFreightOffer $publish): RedirectResponse
    {
        return $this->afterSave($request, $update->handle($offer, $request->user(), $request->validated()), $publish);
    }

    public function publish(Request $request, FreightOffer $offer, PublishFreightOffer $publish): RedirectResponse
    {
        $publish->handle($offer, $request->user());

        return to_route('app.freight.offers.show', $offer)->with('success', __('portail.freight.flash.published'));
    }

    public function cancel(Request $request, FreightOffer $offer, CancelFreightOffer $cancel): RedirectResponse
    {
        $cancel->handle($offer, $request->user());

        return to_route('app.freight.offers.show', $offer)->with('success', __('portail.freight.flash.cancelled'));
    }

    public function close(Request $request, FreightOffer $offer, CloseFreightOffer $close): RedirectResponse
    {
        $close->handle($offer, $request->user());

        return to_route('app.freight.offers.show', $offer)->with('success', __('portail.freight.flash.closed'));
    }

    private function form(Request $request, FreightOffer $offer, Organization $organization): View
    {
        return view('portail.app.freight.form', [
            'offer' => $offer,
            'values' => $offer->exists ? $this->values($offer) : [],
            'truckTypes' => ['' => __('portail.freight.fields.choose'), ...TruckType::options()],
            'canPublish' => $request->user()->can('submit', $organization),
        ]);
    }

    /** @return array<string, mixed> valeurs d'un brouillon, au format des champs du formulaire */
    private function values(FreightOffer $offer): array
    {
        return [
            ...FreightOfferFields::values($offer),
            'weight_t' => $offer->weight_t === null ? null : Figure::input($offer->weight_t),
            'closing_at' => $offer->closing_at?->copy()->setTimezone(config('portail.timezone'))->format('Y-m-d\TH:i'),
        ];
    }

    private function afterSave(SaveFreightOfferRequest $request, FreightOffer $offer, PublishFreightOffer $publish): RedirectResponse
    {
        if (! $request->publishing()) {
            return $offer->isEditable()
                ? to_route('app.freight.offers.edit', $offer)->with('success', __('portail.freight.flash.saved'))
                : to_route('app.freight.offers.show', $offer);
        }

        if ($offer->isEditable()) {
            $publish->handle($offer, $request->user());

            return to_route('app.freight.offers.show', $offer)->with('success', __('portail.freight.flash.published'));
        }

        return to_route('app.freight.offers.show', $offer); // déjà publiée par un premier envoi
    }

    /**
     * Filtres de l'onglet : texte court, type de camion connu, date au format AAAA-MM-JJ. Une valeur invalide est ignorée.
     *
     * @return array<string, string>
     */
    private function filters(Request $request, string $tab): array
    {
        $filters = [];

        foreach (self::FILTERS[$tab] as $name) {
            $value = $request->query($name);
            $value = is_string($value) ? Str::limit(trim(mb_scrub($value)), 100, '') : '';

            $isValid = match ($name) {
                'camion' => TruckType::tryFrom($value) !== null,
                'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)),
                default => $value !== '',
            };

            if ($isValid) {
                $filters[$name] = $value;
            }
        }

        return $filters;
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    private function offers(Organization $organization, array $filters): array
    {
        $market = FreightOffer::query()->marketplace();
        $query = FreightScreen::withListData(clone $market, $organization)
            ->when($filters['origine'] ?? null, fn (Builder $query, string $value) => $query->where('origin', $value))
            ->when($filters['destination'] ?? null, fn (Builder $query, string $value) => $query->where('destination', $value))
            ->when($filters['marchandise'] ?? null, fn (Builder $query, string $value) => $query->where('goods_type', $value))
            ->when($filters['date'] ?? null, fn (Builder $query, string $value) => $query->whereDate('pickup_date', '>=', $value));
        $list = $query->latest('published_at')->latest('id')->paginate(self::PER_PAGE)->appends($filters);

        return [
            'list' => $list,
            'pages' => [$list],
            'choices' => [
                'origine' => FreightScreen::choices($market, 'origin'),
                'destination' => FreightScreen::choices($market, 'destination'),
                'marchandise' => FreightScreen::choices($market, 'goods_type'),
            ],
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    private function capacities(array $filters): array
    {
        $market = FreightCapacity::query()->available();
        $list = (clone $market)->with('organization')
            ->when($filters['origine'] ?? null, fn (Builder $query, string $value) => $query->where('origin', $value))
            ->when($filters['destination'] ?? null, fn (Builder $query, string $value) => $query->where('destination', $value))
            ->when($filters['camion'] ?? null, fn (Builder $query, string $value) => $query->where('truck_type', $value))
            ->when($filters['date'] ?? null, fn (Builder $query, string $value) => $query->whereRaw('coalesce(available_to, available_from) >= ?', [$value]))
            ->orderBy('available_from')->latest('id')->paginate(self::PER_PAGE)->appends($filters);

        return [
            'list' => $list,
            'pages' => [$list],
            'choices' => [
                'origine' => FreightScreen::choices($market, 'origin'),
                'destination' => FreightScreen::choices($market, 'destination'),
                'camion' => ['' => __('portail.freight.filters.all_types'), ...TruckType::options()],
            ],
        ];
    }

    /** @return array<string, mixed> offres, propositions et camions de la structure active, tous statuts */
    private function publications(Organization $organization): array
    {
        $offers = FreightScreen::withListData($organization->freightOffers(), $organization)
            ->latest()->latest('id')->paginate(self::PER_PAGE, pageName: 'page');
        $proposals = FreightProposal::query()->whereBelongsTo($organization)->with(['offer' => fn ($query) => $query->withTrashed()])
            ->latest('id')->paginate(self::PER_PAGE, pageName: 'propositions');
        $capacities = $organization->freightCapacities()->with('organization')
            ->latest()->latest('id')->paginate(self::PER_PAGE, pageName: 'camions');

        return [
            'offers' => $offers,
            'proposals' => $proposals,
            'capacities' => $capacities,
            'pages' => [$offers, $proposals, $capacities],
            'choices' => [],
        ];
    }
}
