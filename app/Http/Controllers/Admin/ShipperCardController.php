<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ShipperCard\CloseShipperCardRenewal;
use App\Actions\ShipperCard\IssueShipperCard;
use App\Actions\ShipperCard\IssueShipperCardAtCounter;
use App\Actions\ShipperCard\ReactivateShipperCard;
use App\Actions\ShipperCard\RefuseShipperCardRequest;
use App\Actions\ShipperCard\RegenerateShipperCardPdf;
use App\Actions\ShipperCard\RenewShipperCard;
use App\Actions\ShipperCard\SuspendShipperCard;
use App\Enums\ShipperCardStatus;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CounterShipperCardRequest;
use App\Http\Requests\Admin\IssueShipperCardRequest;
use App\Http\Requests\Admin\RenewShipperCardRequest;
use App\Http\Requests\Admin\ShipperCardReasonRequest;
use App\Http\Requests\Admin\SuspendShipperCardRequest;
use App\Models\ActivityLog;
use App\Models\ShipperCard;
use App\Support\Admin\CardCounter;
use App\Support\Admin\CardEvent;
use App\Support\Admin\CardPaymentState;
use App\Support\Admin\CardQueue;
use App\Support\Admin\QueueCounts;
use App\Support\Admin\RecordAction;
use App\Support\Admin\TableSort;
use App\Support\DisplayDate;
use App\Support\Files\PrivateFile;
use App\Support\ShipperCard\CardQrCode;
use App\Support\ShipperCard\CardValidity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cartes du chargeur (rôle account_officer) : émission (en ligne ou au guichet), refus d'une demande, renouvellement,
 * clôture d'un renouvellement demandé, suspension, réactivation et PDF. Chaque décision appelle l'action métier
 * (App\Actions\ShipperCard) ; un refus (paiement attendu, transition impossible) revient sur la fiche avec son message.
 * Tarif, durée de validité et format du numéro : [à fournir] par l'OIC.
 */
class ShipperCardController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $counts = CardQueue::counts();
        $tab = CardQueue::tryFrom((string) $request->query('statut')) ?? CardQueue::default($counts);
        [$column, $direction] = $tab->defaultSort();
        $sort = TableSort::from($request, ['requested_at', 'expires_at'], $column, $direction);
        $term = is_string($value = $request->query('q')) ? trim($value) : '';

        $cards = ShipperCard::query()
            ->with('organization:id,uuid,legal_name,ncc')
            ->tap(fn (Builder $query) => $tab->filter($query))
            ->when($term !== '', fn (Builder $query) => $this->search($query, $term));
        $cards = $sort->apply($cards)->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.cards.index', [
            'cards' => $cards,
            'tab' => $tab,
            'counts' => $counts,
            'sort' => $sort,
            'payments' => CardPaymentState::forMany($cards->items()),
            'counter' => CardCounter::action(null),
        ]);
    }

    public function show(ShipperCard $card): View
    {
        $card->load(['organization:id,uuid,legal_name,ncc,verification_status', 'statusHistories.user']);
        $payment = $card->requestPayment();
        $paymentState = CardPaymentState::of($card);
        $next = CardQueue::after($card);

        return view('admin.cards.show', [
            'card' => $card,
            'payment' => $payment,
            'paymentState' => $paymentState,
            'qrCode' => CardQrCode::dataUri($card),
            'pdfReady' => $card->hasDocument() && PrivateFile::exists($card->pdf_path),
            'actions' => $this->actions($card, $paymentState === CardPaymentState::Due),
            'next' => $next ? route('admin.cards.show', $next) : null,
            'events' => ActivityLog::query()->with('user')->whereMorphedTo('subject', $card)
                ->whereIn('action', CardEvent::cases())->latest('id')->limit(50)->get(),
        ]);
    }

    public function issue(IssueShipperCardRequest $request, ShipperCard $card, IssueShipperCard $action): RedirectResponse
    {
        return $this->run($card, fn () => $action->handle($card, $request->user(), $request->validated('number'), $request->validated('expires_on')),
            fn () => 'Carte n° '.$card->number.' émise, valable jusqu’au '.DisplayDate::format($card->expires_at, 'DD/MM/YYYY').'. Le PDF est en préparation ; la structure en est prévenue.');
    }

    public function renew(RenewShipperCardRequest $request, ShipperCard $card, RenewShipperCard $action): RedirectResponse
    {
        return $this->run($card, fn () => $action->handle($card, $request->user(), $request->validated('expires_on')),
            fn () => 'Carte n° '.$card->number.' renouvelée jusqu’au '.DisplayDate::format($card->expires_at, 'DD/MM/YYYY').'. Le PDF est refait ; la structure en est prévenue.');
    }

    public function suspend(SuspendShipperCardRequest $request, ShipperCard $card, SuspendShipperCard $action): RedirectResponse
    {
        return $this->run($card, fn () => $action->handle($card, $request->user(), $request->reason()),
            fn () => 'Carte n° '.$card->number.' suspendue. La structure en est prévenue, avec le motif.');
    }

    public function reactivate(Request $request, ShipperCard $card, ReactivateShipperCard $action): RedirectResponse
    {
        return $this->run($card, fn () => $action->handle($card, $request->user()),
            fn () => 'Carte n° '.$card->number.' réactivée : statut « '.$card->status->label().' ». La structure en est prévenue.');
    }

    /** Refus `payment.already_paid` : une demande payée ne se refuse pas (remboursement [à fournir]). */
    public function refuse(ShipperCardReasonRequest $request, ShipperCard $card, RefuseShipperCardRequest $action): RedirectResponse
    {
        return $this->run($card, fn () => $action->handle($card, $request->user(), $request->reason()),
            fn () => 'Demande de carte refusée. La structure en est prévenue, avec le motif ; elle peut faire une nouvelle demande.');
    }

    /** Refus `payment.already_paid` (renouvellement payé) et `shipper_card.no_open_request`. */
    public function closeRenewal(ShipperCardReasonRequest $request, ShipperCard $card, CloseShipperCardRenewal $action): RedirectResponse
    {
        return $this->run($card, fn () => $action->handle($card, $request->user(), $request->reason()),
            fn () => 'Renouvellement demandé clos : la carte garde son statut et son échéance. La structure en est prévenue, avec le motif.');
    }

    /**
     * Carte créée et émise au guichet, pour une structure vérifiée sans carte (ou dont la demande a été refusée). Refus
     * `shipper_card.organization_not_verified` et `shipper_card.already_exists` : retour à la page d'origine.
     */
    public function counter(CounterShipperCardRequest $request, IssueShipperCardAtCounter $action): RedirectResponse
    {
        try {
            $card = $action->handle($request->organization(), $request->user(), $request->validated('number'), $request->validated('expires_on'));
        } catch (PortailException $e) {
            return redirect()->back(fallback: route('admin.cards.index'))->with('error', $e->getMessage());
        }

        Cache::forget(QueueCounts::CACHE_KEY);

        return redirect()->route('admin.cards.show', $card)->with('success', 'Carte n° '.$card->number.' émise au guichet, valable jusqu’au '
            .DisplayDate::format($card->expires_at, 'DD/MM/YYYY').'. Le PDF est en préparation ; la structure en est prévenue.');
    }

    public function regeneratePdf(Request $request, ShipperCard $card, RegenerateShipperCardPdf $action): RedirectResponse
    {
        return $this->run($card, fn () => $action->handle($card, $request->user()),
            fn () => 'Le PDF de la carte est en cours de préparation. Rechargez la page dans un instant pour le télécharger.');
    }

    /** PDF d'une carte en cours de validité, lu par l'agent (après `viewAny` sur la route). */
    public function pdf(ShipperCard $card): StreamedResponse|RedirectResponse
    {
        abort_unless($card->hasDocument(), 404);

        if (! PrivateFile::exists($card->pdf_path)) {
            return redirect()->route('admin.cards.show', $card)->with('error', __('domain.shipper_card_pdf_pending'));
        }

        return PrivateFile::download($card->pdf_path, 'carte-chargeur-'.(str($card->number)->slug() ?: $card->uuid).'.pdf');
    }

    /**
     * Un refus du domaine ramène à la fiche, relue, avec son message.
     *
     * @param  callable(): mixed  $action
     * @param  callable(): string  $success  message construit après l'action (numéro, échéance et statut à jour)
     */
    private function run(ShipperCard $card, callable $action, callable $success): RedirectResponse
    {
        $response = redirect()->route('admin.cards.show', $card);

        try {
            $action();
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        Cache::forget(QueueCounts::CACHE_KEY);

        return $response->with('success', $success());
    }

    /** @param  Builder<ShipperCard>  $query */
    private function search(Builder $query, string $term): void
    {
        $text = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        $query->where(fn (Builder $query) => $query
            ->whereRaw("number like ? escape '!'", [$text])
            ->orWhereHas('organization', fn (Builder $query) => $query
                ->whereRaw("legal_name like ? escape '!'", [$text])
                ->orWhereRaw("ncc like ? escape '!'", [$text])));
    }

    /** @return list<RecordAction> */
    private function actions(ShipperCard $card, bool $awaitingPayment): array
    {
        $help = 'Ce texte est envoyé par e-mail, dans le portail et sur l’application aux titulaires et gestionnaires de la structure, et reste affiché sur leur carte. N’y mettez aucune note interne.';
        $expiry = ['proposed' => CardValidity::proposed($card), 'earliest' => CardValidity::earliest($card), 'months' => CardValidity::months()];
        $reactivateTo = CardValidity::statusFor($card);

        $paid = $card->hasOpenRequest() && $card->hasConfirmedPayment();

        return [
            ...$awaitingPayment ? [] : [
                RecordAction::transition('issue', 'Émettre la carte', route('admin.cards.issue', $card), $card, 'issue', ShipperCardStatus::Active, 'success',
                    confirm: 'Saisissez le numéro attribué et l’échéance. Le QR code est créé, le PDF préparé, et la structure prévenue.',
                    from: [ShipperCardStatus::Pending], form: 'admin.cards.partials.issue-fields', formData: [...$expiry, 'withNumber' => true]),
                RecordAction::transition('renew', 'Renouveler la carte', route('admin.cards.renew', $card), $card, 'renew', ShipperCardStatus::Active, 'success',
                    confirm: ($card->hasOpenRequest() ? 'Renouvellement demandé par la structure.' : 'Aucune demande de la structure : renouvellement à l’initiative de l’OIC (règlement au guichet, par exemple).')
                        .' Le numéro et le QR code ne changent pas ; le PDF est refait et la structure prévenue.',
                    from: [ShipperCardStatus::Active, ShipperCardStatus::Expiring, ShipperCardStatus::Expired], form: 'admin.cards.partials.issue-fields', formData: [...$expiry, 'withNumber' => false]),
            ],
            ...$paid ? [] : [RecordAction::transition('refuse', 'Refuser la demande', route('admin.cards.refuse', $card), $card, 'refuse', ShipperCardStatus::Refused, 'error', reason: true,
                confirm: 'La demande est close sans carte. La structure lit le motif et peut faire une nouvelle demande.'.($card->amountDue() !== null ? ' Le paiement en attente est annulé.' : ''),
                from: [ShipperCardStatus::Pending], reasonHint: 'lu par le chargeur', reasonHelp: $help, dismiss: 'Ne pas refuser', reasonMax: 500)],
            ...$card->isIssued() && $card->hasOpenRequest() && ! $paid ? [RecordAction::permitted('close-renewal', 'Clore le renouvellement', route('admin.cards.close-renewal', $card), $card, 'closeRenewal', 'error', reason: true,
                confirm: 'Le renouvellement demandé est clos sans changer la carte : son statut et son échéance restent. La structure lit le motif et peut demander un nouveau renouvellement.'
                    .($card->amountDue() !== null ? ' Le paiement en attente est annulé.' : ''),
                reasonHint: 'lu par le chargeur', reasonHelp: $help, dismiss: 'Ne pas clore', reasonMax: 500)] : [],
            ...$card->isRefused() && $card->organization ? [CardCounter::action($card->organization)] : [],
            RecordAction::transition('suspend', 'Suspendre la carte', route('admin.cards.suspend', $card), $card, 'suspend', ShipperCardStatus::Suspended, 'error', reason: true,
                confirm: 'La carte n’est plus valable : la vérification publique l’indique, son PDF n’est plus fourni et elle ne se renouvelle pas. Vous pourrez la réactiver.',
                reasonHint: 'lu par le chargeur', reasonHelp: $help, reasonMax: 500),
            RecordAction::transition('reactivate', 'Réactiver la carte', route('admin.cards.reactivate', $card), $card, 'reactivate', $reactivateTo,
                confirm: 'Selon son échéance, la carte redevient « '.$reactivateTo->label().' ». Le motif de suspension est effacé et la structure prévenue.',
                from: [ShipperCardStatus::Suspended]),
            ...$card->hasDocument() ? [RecordAction::permitted('regenerate-pdf', 'Refaire le PDF', route('admin.cards.pdf.regenerate', $card), $card, 'regeneratePdf',
                confirm: 'Le PDF est préparé de nouveau, en arrière-plan, avec les données actuelles de la carte. À utiliser après un échec de préparation ou un changement de modèle.')] : [],
        ];
    }
}
