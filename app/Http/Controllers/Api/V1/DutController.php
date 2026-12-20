<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Dut\CancelDutDocument;
use App\Actions\Dut\CreateDutDraft;
use App\Actions\Dut\IssueDutDocument;
use App\Actions\Dut\MarkDutDelivered;
use App\Actions\Dut\MarkDutInTransit;
use App\Actions\Dut\UpdateDutDraft;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Dut\ListDutRequest;
use App\Http\Requests\Api\V1\Dut\StoreDutRequest;
use App\Http\Requests\Api\V1\Dut\UpdateDutRequest;
use App\Http\Resources\V1\DutDetailResource;
use App\Http\Resources\V1\DutResource;
use App\Http\Resources\V1\StatusHistoryResource;
use App\Models\DutDocument;
use App\Support\Files\PrivateFile;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Routes d'un DUT : `can:view,dut` (routes/api.php) répond 404 hors de la structure, avant toute validation. */
class DutController extends Controller
{
    private const RELATIONS = ['organization', 'bscRequest', 'convoy'];

    /** DUT de la structure active. Filtres `filter[status]` (valeurs séparées par des virgules) et `filter[q]`. */
    public function index(ListDutRequest $request): AnonymousResourceCollection
    {
        $query = $request->user()->currentOrganization()->dutDocuments()->with(self::RELATIONS);

        if ($statuses = $request->statuses()) {
            $query->whereIn('status', $statuses);
        }

        if ($term = $request->validated('filter.q')) {
            $query->search($term);
        }

        return DutResource::collection($request->paginate($query));
    }

    /** Nouveau brouillon (201), ou DUT déjà créé avec le même `client_uuid` (200, sans modification). */
    public function store(StoreDutRequest $request, CreateDutDraft $create): JsonResponse
    {
        $dut = $create->handle($request->user()->currentOrganization(), $request->user(), $request->validated());

        return $this->detail($dut)->response()->setStatusCode($dut->wasRecentlyCreated ? 201 : 200);
    }

    /** DUT complet : informations manquantes, adresse du QR code et actions possibles. */
    public function show(DutDocument $dut): DutDetailResource
    {
        return $this->detail($dut);
    }

    /** Enregistre quelques champs d'un brouillon. */
    public function update(UpdateDutRequest $request, DutDocument $dut, UpdateDutDraft $update): DutDetailResource
    {
        return $this->detail($update->handle($dut, $request->user(), $request->validated()));
    }

    /** Émet le DUT, après un contrôle complet. Il ne se modifie plus ensuite. */
    #[HeaderParameter('Idempotency-Key', description: 'UUID généré par l’application ; la même clé renvoie la même réponse pendant 24 h.', required: true, format: 'uuid')]
    public function issue(Request $request, DutDocument $dut, IssueDutDocument $issue): DutDetailResource
    {
        return $this->detail($issue->handle($dut, $request->user()));
    }

    /** Enregistre le départ du camion. */
    public function depart(Request $request, DutDocument $dut, MarkDutInTransit $depart): DutDetailResource
    {
        return $this->detail($depart->handle($dut, $request->user()));
    }

    /** Enregistre l'arrivée du camion. */
    public function deliver(Request $request, DutDocument $dut, MarkDutDelivered $deliver): DutDetailResource
    {
        return $this->detail($deliver->handle($dut, $request->user()));
    }

    /** Annule un brouillon, ou un DUT émis qui n'est pas parti. */
    public function cancel(Request $request, DutDocument $dut, CancelDutDocument $cancel): DutDetailResource
    {
        return $this->detail($cancel->handle($dut, $request->user()));
    }

    /** Changements de statut, du plus récent au plus ancien. */
    public function history(DutDocument $dut): AnonymousResourceCollection
    {
        return StatusHistoryResource::collection(
            $dut->statusHistories()->with('user')->get()->each->setRelation('subject', $dut),
        );
    }

    /** Adresse signée du PDF, valable 15 minutes, à appeler avec le jeton. */
    public function pdf(DutDocument $dut): JsonResponse
    {
        $this->ensurePdf($dut);
        $expires = now()->addMinutes(PrivateFile::LINK_MINUTES);

        return response()->json(['data' => [
            'download_url' => url()->temporarySignedRoute('api.v1.dut.pdf.download', $expires, ['dut' => $dut->uuid]),
            'expires_at' => $expires->toIso8601String(),
        ]]);
    }

    /** Fichier PDF. Adresse fournie par `GET /dut/{dut}/pdf`. */
    public function downloadPdf(DutDocument $dut): StreamedResponse
    {
        $this->ensurePdf($dut);

        return PrivateFile::download($dut->pdf_path, $dut->reference.'.pdf');
    }

    private function ensurePdf(DutDocument $dut): void
    {
        if (! $dut->hasPdf()) {
            throw ActionRefused::because('dut.not_issued');
        }

        if (! PrivateFile::exists($dut->pdf_path)) {
            throw ActionRefused::because('dut.pdf_pending', retryAfter: 30);
        }
    }

    private function detail(DutDocument $dut): DutDetailResource
    {
        return new DutDetailResource($dut->load(self::RELATIONS));
    }
}
