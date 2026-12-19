<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Bsc\AddBscDocument;
use App\Actions\Bsc\RemoveBscDocument;
use App\Enums\BscDocumentKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Bsc\StoreBscDocumentRequest;
use App\Http\Resources\V1\BscDocumentResource;
use App\Models\BscDocument;
use App\Models\BscRequest;
use App\Support\Files\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Mêmes contrôles que BscController ; la pièce est cherchée dans le dossier de l'adresse. */
class BscDocumentController extends Controller
{
    /** Ajoute une pièce : PDF, JPG ou PNG, 10 Mo au plus. */
    public function store(StoreBscDocumentRequest $request, BscRequest $bsc, AddBscDocument $add): JsonResponse
    {
        $document = $add->handle($bsc, $request->user(), $request->enum('kind', BscDocumentKind::class), $request->file('file'));

        return (new BscDocumentResource($document))->response()->setStatusCode(201);
    }

    /** Fichier d'une pièce. Adresse fournie par `download_url`, à appeler avec le jeton. */
    public function download(BscRequest $bsc, BscDocument $document): StreamedResponse
    {
        return PrivateFile::download($document->path, $document->original_name);
    }

    /** Retire une pièce qui n'a pas été acceptée par l'OIC. */
    public function destroy(Request $request, BscRequest $bsc, BscDocument $document, RemoveBscDocument $remove): Response
    {
        $remove->handle($document, $request->user());

        return response()->noContent();
    }
}
