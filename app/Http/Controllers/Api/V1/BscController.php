<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Bsc\CancelBscRequest;
use App\Actions\Bsc\CreateBscDraft;
use App\Actions\Bsc\DuplicateBscRequest;
use App\Actions\Bsc\SubmitBscRequest;
use App\Actions\Bsc\UpdateBscDraft;
use App\Enums\BscStatus;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bsc\ListBscRequest;
use App\Http\Requests\Api\V1\Bsc\StoreBscRequest;
use App\Http\Requests\Api\V1\Bsc\UpdateBscRequest;
use App\Http\Resources\V1\BscDetailResource;
use App\Http\Resources\V1\BscResource;
use App\Http\Resources\V1\StatusHistoryResource;
use App\Models\BscRequest;
use App\Support\Files\PrivateFile;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Routes d'un dossier : `can:view,bsc` (routes/api.php) répond 404 hors de la structure, avant toute validation. */
class BscController extends Controller
{
    /** BSC de la structure active. Filtres `filter[status]` (valeurs séparées par des virgules) et `filter[q]`. */
    public function index(ListBscRequest $request): AnonymousResourceCollection
    {
        $query = $request->user()->currentOrganization()->bscRequests()->with(['organization', 'documents']);

        if ($statuses = $request->statuses()) {
            $query->whereIn('status', $statuses);
        }

        if ($term = $request->validated('filter.q')) {
            $query->where(function (Builder $query) use ($term) {
                foreach (['reference', 'bill_of_lading', 'vessel_name', 'goods_description'] as $column) {
                    $query->orWhereLike($column, '%'.str_replace(['%', '_'], '', $term).'%');
                }
            });
        }

        return BscResource::collection($request->paginate($query));
    }

    /** Nouveau brouillon (201), ou dossier déjà créé avec le même `client_uuid` (200, sans modification). */
    public function store(StoreBscRequest $request, CreateBscDraft $create): JsonResponse
    {
        $bsc = $create->handle($request->user()->currentOrganization(), $request->user(), $request->validated());

        return $this->detail($bsc)->response()->setStatusCode($bsc->wasRecentlyCreated ? 201 : 200);
    }

    /** Dossier complet : pièces, paiement, informations manquantes et actions possibles. */
    public function show(BscRequest $bsc): BscDetailResource
    {
        return $this->detail($bsc);
    }

    /** Enregistre quelques champs d'un brouillon ou d'un dossier à compléter. */
    public function update(UpdateBscRequest $request, BscRequest $bsc, UpdateBscDraft $update): BscDetailResource
    {
        return $this->detail($update->handle($bsc, $request->user(), $request->validated()));
    }

    /** Envoie le dossier à l'OIC, après un contrôle complet. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function submit(Request $request, BscRequest $bsc, SubmitBscRequest $submit): BscDetailResource
    {
        return $this->detail($submit->handle($bsc, $request->user()));
    }

    /** Annule un brouillon ou un dossier à compléter. */
    public function cancel(Request $request, BscRequest $bsc, CancelBscRequest $cancel): BscDetailResource
    {
        return $this->detail($cancel->handle($bsc, $request->user()));
    }

    /**
     * Refait une demande refusée : nouveau brouillon (201) avec les informations déjà saisies, sans les pièces, ou
     * brouillon déjà créé avec le même `client_uuid` (200).
     */
    public function duplicate(Request $request, BscRequest $bsc, DuplicateBscRequest $duplicate): JsonResponse
    {
        $clientUuid = $request->validate(['client_uuid' => ['required', 'uuid']])['client_uuid'];
        $draft = $duplicate->handle($bsc, $request->user(), $clientUuid);

        return $this->detail($draft)->response()->setStatusCode($draft->wasRecentlyCreated ? 201 : 200);
    }

    /** Changements de statut, du plus récent au plus ancien. */
    public function history(BscRequest $bsc): AnonymousResourceCollection
    {
        return StatusHistoryResource::collection(
            $bsc->statusHistories()->with('user')->get()->each->setRelation('subject', $bsc),
        );
    }

    /** Adresse signée du PDF, valable 15 minutes, à appeler avec le jeton. */
    public function pdf(BscRequest $bsc): JsonResponse
    {
        $this->ensurePdf($bsc);
        $expires = now()->addMinutes(PrivateFile::LINK_MINUTES);

        return response()->json(['data' => [
            'download_url' => url()->temporarySignedRoute('api.v1.bsc.pdf.download', $expires, ['bsc' => $bsc->uuid]),
            'expires_at' => $expires->toIso8601String(),
        ]]);
    }

    /** Fichier PDF. Adresse fournie par `GET /bsc/{bsc}/pdf`. */
    public function downloadPdf(BscRequest $bsc): StreamedResponse
    {
        $this->ensurePdf($bsc);

        return PrivateFile::download($bsc->pdf_path, $bsc->reference.'.pdf');
    }

    private function ensurePdf(BscRequest $bsc): void
    {
        if ($bsc->status !== BscStatus::Validated) {
            throw ActionRefused::because('bsc.not_validated');
        }

        if (! PrivateFile::exists($bsc->pdf_path)) {
            throw ActionRefused::because('bsc.pdf_pending', retryAfter: 30);
        }
    }

    private function detail(BscRequest $bsc): BscDetailResource
    {
        return new BscDetailResource($bsc->load(['organization', 'documents', 'latestPayment']));
    }
}
