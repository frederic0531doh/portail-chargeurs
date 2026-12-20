<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Dut\CancelDutOnRequest;
use App\Actions\Dut\RetryDutPdf;
use App\Enums\DutStatus;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\ActivityLog;
use App\Models\DutDocument;
use App\Models\StatusHistory;
use App\Support\Admin\DutEvent;
use App\Support\Admin\DutRegister;
use App\Support\Admin\RecordAction;
use App\Support\Admin\TableSort;
use App\Support\Dut\DutQrCode;
use App\Support\Dut\DutVerification;
use App\Support\Files\PrivateFile;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Consultation des DUT émis par les chargeurs, et annulation à leur demande (App\Actions\Dut). */
class DutController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $sort = TableSort::from($request, ['reference', 'departure_at', 'issued_at'], 'issued_at', 'desc');
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $statuses = array_values(array_filter(DutStatus::cases(), fn (DutStatus $case) => $case !== DutStatus::Draft));
        $status = DutStatus::tryFrom($filter('statut'));
        $status = in_array($status, $statuses, true) ? $status : null;

        $filtered = fn () => DutRegister::issuedBetween(DutRegister::issued(), $filter('du'), $filter('au'))
            ->when($filter('q') !== '', fn (Builder $query) => DutRegister::search($query, $filter('q')));

        return view('admin.dut.index', [
            'duts' => $sort->apply($filtered()->with('organization')->when($status, fn (Builder $query) => $query->where('status', $status)))->paginate(self::PER_PAGE),
            'sort' => $sort,
            'statuses' => $statuses,
            'status' => $status,
            'counts' => $filtered()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all(),
            'from' => $filter('du'),
            'to' => $filter('au'),
        ]);
    }

    public function show(string $dut): View
    {
        $dut = $this->find($dut);
        $dut->load(['organization', 'creator', 'bscRequest', 'convoy', 'statusHistories.user']);
        $events = ActivityLog::query()->with('user')->whereMorphedTo('subject', $dut)->whereIn('action', DutEvent::cases())->latest('id')->get();
        $hasPdf = $dut->hasPdf() && PrivateFile::exists($dut->pdf_path);

        return view('admin.dut.show', [
            'dut' => $dut,
            'departed' => $this->reached($dut, DutStatus::InTransit),
            'cancelled' => $this->reached($dut, DutStatus::Cancelled),
            'qrCode' => DutQrCode::dataUri($dut),
            'isValid' => $dut->qr_token !== null && (DutVerification::find($dut->qr_token)['is_valid'] ?? false),
            'hasPdf' => $hasPdf,
            'pdfFailed' => $events->first(fn (ActivityLog $log) => $log->action !== DutEvent::Created->value)?->action === DutEvent::PdfFailed->value,
            'pdfActions' => $dut->hasPdf() && ! $hasPdf
                ? [RecordAction::permitted('retry-pdf', 'Relancer la préparation du PDF', route('admin.dut.pdf.retry', $dut), $dut, 'retryPdf')] : [],
            'actions' => [
                RecordAction::transition('cancel', 'Annuler le DUT', route('admin.dut.cancel', $dut), $dut, 'cancelOnRequest', DutStatus::Cancelled, 'error', reason: true,
                    confirm: 'N’annulez ce DUT qu’à la demande du chargeur. Si le transport a toujours lieu, le chargeur devra émettre un autre DUT.',
                    from: [DutStatus::Issued],
                    reasonHelp: 'Ce texte est envoyé par e-mail et dans le portail à tous les membres actifs de la structure, et reste visible dans leur dossier. N’y mettez aucune note interne.',
                    warning: 'L’annulation est définitive. Le QR code indiquera aussitôt que le document n’est pas valable.',
                    dismiss: 'Ne pas annuler'),
            ],
            'events' => $events,
        ]);
    }

    /** Document PDF d'un DUT émis et non annulé. */
    public function document(string $dut): StreamedResponse
    {
        $dut = $this->find($dut);
        abort_unless($dut->hasPdf(), 404);

        return PrivateFile::download($dut->pdf_path, "{$dut->reference}.pdf");
    }

    public function cancel(ReasonRequest $request, string $dut, CancelDutOnRequest $action): RedirectResponse
    {
        return $this->run($dut, fn (DutDocument $dut) => $action->handle($dut, $request->user(), $request->reason()),
            fn (DutDocument $dut) => "DUT {$dut->reference} annulé. Les membres de la structure en sont prévenus, avec le motif.");
    }

    public function retryPdf(Request $request, string $dut, RetryDutPdf $action): RedirectResponse
    {
        $record = $this->find($dut);

        if ($record->hasPdf() && PrivateFile::exists($record->pdf_path)) {
            return redirect()->route('admin.dut.show', $record)->with('info', "Le document {$record->reference} est déjà disponible.");
        }

        return $this->run($dut, fn (DutDocument $dut) => $action->handle($dut, $request->user()),
            fn (DutDocument $dut) => "Préparation du document {$dut->reference} relancée. Rechargez la page dans un instant.");
    }

    /**
     * Un refus du domaine (camion parti ou DUT annulé entre-temps) ramène à la fiche, relue, avec son message.
     *
     * @param  callable(DutDocument): mixed  $action
     * @param  callable(DutDocument): string  $success
     */
    private function run(string $uuid, callable $action, callable $success): RedirectResponse
    {
        $dut = $this->find($uuid);
        $response = redirect()->route('admin.dut.show', $dut);

        try {
            $action($dut);
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        return $response->with('success', $success($dut));
    }

    private function find(string $uuid): DutDocument
    {
        return DutRegister::issued()->where('uuid', $uuid)->firstOrFail();
    }

    private function reached(DutDocument $dut, DutStatus $status): ?StatusHistory
    {
        return $dut->statusHistories->first(fn (StatusHistory $history) => $history->to === $status->value);
    }
}
