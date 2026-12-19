<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Bsc\AddBscDocument;
use App\Actions\Bsc\RemoveBscDocument;
use App\Enums\BscDocumentKind;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\BscScreen;
use App\Http\Requests\Portail\Bsc\StoreBscDocumentRequest;
use App\Models\BscDocument;
use App\Models\BscRequest;
use App\Models\Payment;
use App\Support\Files\PrivateFile;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pièces, BSC en PDF et reçu. La pièce et le paiement sont cherchés dans le dossier de l'adresse, dont la policy est
 * vérifiée par la route. Une adresse signée expirée ramène au dossier, où un nouveau lien est prêt.
 */
class BscFileController extends Controller
{
    public function store(StoreBscDocumentRequest $request, BscRequest $bsc, AddBscDocument $add): RedirectResponse
    {
        $added = $request->hasAttachment();

        if ($added) {
            $add->handle($bsc, $request->user(), $request->enum('kind', BscDocumentKind::class), $request->file('file'));
        }

        $response = to_route('app.bsc.step', [$bsc, $request->continues() ? 4 : 3]);

        return $added ? $response->with('success', __('portail.bsc.flash.document_added')) : $response;
    }

    public function destroy(Request $request, BscRequest $bsc, BscDocument $document, RemoveBscDocument $remove): RedirectResponse
    {
        $remove->handle($document, $request->user());

        return to_route('app.bsc.step', [$bsc, 3])->with('success', __('portail.bsc.flash.document_removed'));
    }

    public function document(Request $request, BscRequest $bsc, BscDocument $document): StreamedResponse|RedirectResponse
    {
        Gate::authorize('view', $document);

        return $this->signed($request, $bsc, fn () => PrivateFile::download($document->path, $document->original_name));
    }

    public function pdf(Request $request, BscRequest $bsc, BscScreen $screen): StreamedResponse|RedirectResponse
    {
        abort_unless($screen->pdfReady($request->user(), $bsc), 404);

        return $this->signed($request, $bsc, fn () => PrivateFile::download($bsc->pdf_path, $bsc->reference.'.pdf'));
    }

    public function receipt(Request $request, BscRequest $bsc, Payment $payment): StreamedResponse|RedirectResponse
    {
        Gate::authorize('view', $payment);

        return $this->signed($request, $bsc, fn () => PrivateFile::download($payment->receipt_path, 'recu-'.$bsc->reference.'.pdf'));
    }

    /** @param  Closure(): StreamedResponse  $download */
    private function signed(Request $request, BscRequest $bsc, Closure $download): StreamedResponse|RedirectResponse
    {
        return $request->hasValidSignature()
            ? $download()
            : to_route('app.bsc.show', $bsc)->with('error', __('portail.bsc.flash.link_expired'));
    }
}
