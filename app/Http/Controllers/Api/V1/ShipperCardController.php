<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ShipperCard\RequestShipperCard;
use App\Actions\ShipperCard\RequestShipperCardRenewal;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ShipperCardResource;
use App\Models\ShipperCard;
use App\Support\Files\PrivateFile;
use App\Support\ShipperCard\CardAbilities;
use App\Support\ShipperCard\CardValidity;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Carte du chargeur de la structure active (une par structure). */
class ShipperCardController extends Controller
{
    /** Carte de la structure active, ou `data: null` ; `meta` dit si une demande est possible, et le tarif s'il est connu. */
    public function show(Request $request): JsonResponse
    {
        $organization = $request->user()->currentOrganization();
        $card = $organization->shipperCards()->with('organization')->first();

        return response()->json([
            'data' => $card ? new ShipperCardResource($card) : null,
            'meta' => [
                'can_request' => CardAbilities::canRequest($request->user(), $organization, $card),
                'fee_xof' => CardValidity::fee(),
                'validity_months' => CardValidity::months(),
            ],
        ]);
    }

    /** Première demande de carte (201), ou nouvelle demande après un refus (même carte). Titulaire ou gestionnaire, structure vérifiée. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function store(Request $request, RequestShipperCard $requestCard): JsonResponse
    {
        $card = $requestCard->handle($request->user()->currentOrganization(), $request->user());

        return (new ShipperCardResource($card->load('organization')))->response()->setStatusCode(201);
    }

    /** Demande de renouvellement ; l'OIC le conclut, après le paiement si un tarif est connu. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function renew(Request $request, RequestShipperCardRenewal $renew): ShipperCardResource
    {
        $card = $renew->handle($this->card($request), $request->user());

        return new ShipperCardResource($card->load('organization'));
    }

    /** Adresse signée du PDF, valable 15 minutes. */
    public function pdf(Request $request): JsonResponse
    {
        $card = $this->card($request);
        $this->ensurePdf($card);
        $expires = now()->addMinutes(PrivateFile::LINK_MINUTES);

        return response()->json(['data' => [
            'download_url' => url()->temporarySignedRoute('api.v1.shipper-card.pdf.download', $expires, ['card' => $card->uuid]),
            'expires_at' => $expires->toIso8601String(),
        ]]);
    }

    /** Fichier PDF. Adresse fournie par `GET /shipper-card/pdf`. */
    public function downloadPdf(ShipperCard $card): StreamedResponse
    {
        $this->ensurePdf($card);

        return PrivateFile::download($card->pdf_path, 'carte-chargeur-'.str($card->number)->slug().'.pdf');
    }

    private function card(Request $request): ShipperCard
    {
        return $request->user()->currentOrganization()->shipperCards()->firstOrFail();
    }

    private function ensurePdf(ShipperCard $card): void
    {
        if (! $card->hasDocument()) {
            throw ActionRefused::because('shipper_card.no_document');
        }

        if (! PrivateFile::exists($card->pdf_path)) {
            throw ActionRefused::because('shipper_card.pdf_pending', retryAfter: 30);
        }
    }
}
