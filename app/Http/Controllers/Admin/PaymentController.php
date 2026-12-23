<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Payment\ExportPayments;
use App\Actions\Payment\RecordPaymentRefund;
use App\Enums\PaymentStatus;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RefundPaymentRequest;
use App\Models\Organization;
use App\Models\Payment;
use App\Support\Admin\PaymentRecord;
use App\Support\Admin\RecordAction;
use App\Support\Files\PrivateFile;
use App\Support\Money;
use App\Support\Payment\PaymentJournal;
use App\Support\Payment\PaymentSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Paiements (rôle finance) : liste filtrable (PaymentSearch), fiche avec le journal du prestataire (PaymentJournal), reçu,
 * remboursement enregistré (RecordPaymentRefund, fait hors ligne) et export comptable CSV (ExportPayments).
 * Prestataire, procédure de remboursement et format comptable : [à fournir] par l'OIC.
 */
class PaymentController extends Controller
{
    private const PER_PAGE = 25;

    public const FILTERS = ['status', 'type', 'from', 'to', 'organization', 'provider', 'q'];

    public function index(Request $request): View
    {
        $validator = Validator::make(Arr::only($request->query(), self::FILTERS), PaymentSearch::rules());
        $filters = array_filter($validator->valid(), fn ($value) => is_string($value) && trim($value) !== '');

        return view('admin.payments.index', [
            'payments' => PaymentSearch::query($filters)->paginate(self::PER_PAGE)->withQueryString(),
            'filters' => $filters,
            'invalid' => array_keys($validator->invalid()),
            'statuses' => collect(PaymentStatus::cases())->mapWithKeys(fn (PaymentStatus $status) => [$status->value => $status->label()])->all(),
            'types' => PaymentRecord::types(),
            'organizations' => Organization::query()->whereIn('id', Payment::query()->select('organization_id'))
                ->orderBy('legal_name')->pluck('legal_name', 'uuid')->all(),
            'providers' => Payment::query()->whereNotNull('provider')->distinct()->orderBy('provider')->pluck('provider', 'provider')->all(),
            'maxDays' => ExportPayments::MAX_DAYS,
        ]);
    }

    public function show(Request $request, Payment $payment): View
    {
        $payment->load(['organization:id,uuid,legal_name,ncc', 'payable', 'creator:id,name', 'refunder:id,name', 'statusHistories.user']);

        return view('admin.payments.show', [
            'payment' => $payment,
            'journal' => PaymentJournal::for($payment),
            'payableUrl' => PaymentRecord::url($payment, $request->user()),
            'hasReceipt' => in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true) && PrivateFile::exists($payment->receipt_path),
            'actions' => [
                RecordAction::transition('refund', 'Enregistrer un remboursement', route('admin.payments.refund', $payment), $payment, 'refund', PaymentStatus::Refunded, 'error',
                    reason: true,
                    confirm: 'Montant remboursé : '.Money::xof((int) $payment->amount_xof).', en totalité. Procédure de remboursement : [à fournir] par l’OIC.',
                    reasonHint: 'lu par le chargeur',
                    reasonHelp: 'Le motif et la référence du virement sont envoyés à la personne qui a payé (e-mail, portail, application).',
                    warning: 'Le remboursement se fait hors ligne (virement, guichet) : ce bouton ne fait que l’enregistrer, sans aucun appel au prestataire. Le statut du dossier ne change pas, mais il ne pourra plus être payé en ligne.',
                    form: 'admin.payments.partials.refund-fields', dismiss: 'Ne pas enregistrer', reasonMax: 500),
            ],
        ]);
    }

    /** Reçu d'un paiement confirmé, même remboursé depuis. */
    public function receipt(Payment $payment): StreamedResponse|RedirectResponse
    {
        Gate::authorize('downloadReceipt', $payment);
        abort_unless(in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true), 404);

        if (! PrivateFile::exists($payment->receipt_path)) {
            return redirect()->route('admin.payments.show', $payment)->with('error', __('domain.payment_receipt_pending'));
        }

        return PrivateFile::download($payment->receipt_path, 'recu-'.$payment->uuid.'.pdf');
    }

    /** Refus `payment.invalid_transition` : paiement non confirmé ou déjà remboursé. */
    public function refund(RefundPaymentRequest $request, Payment $payment, RecordPaymentRefund $action): RedirectResponse
    {
        $response = redirect()->route('admin.payments.show', $payment);

        try {
            $action->handle($payment, $request->user(), $request->validated());
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        return $response->with('success', 'Remboursement de '.Money::xof((int) $payment->amount_xof).' enregistré. La personne qui a payé en est prévenue, avec le motif et la référence du virement ; le dossier ne se paie plus en ligne.');
    }

    /** CSV en flux, écrit par l'action ; une période invalide ou trop longue revient à la liste. */
    public function export(Request $request, ExportPayments $action): StreamedResponse|RedirectResponse
    {
        try {
            return $action->handle($request->user(), Arr::only($request->query(), self::FILTERS));
        } catch (ValidationException $e) {
            return redirect()->route('admin.payments.index', Arr::except($request->query(), ['from', 'to']))
                ->withErrors($e->errors(), 'export')->withInput($request->query());
        }
    }
}
