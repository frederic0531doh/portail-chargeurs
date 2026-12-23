<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Téléchargement public d'un document (module Documents, docs/portail/domaine.md). Un document non publié, retiré ou
 * sans fichier répond 404, comme un document inconnu. Le fichier n'est jamais ouvert dans la page.
 */
class DocumentDownloadController extends Controller
{
    public function __invoke(Document $document): StreamedResponse
    {
        abort_unless($document->isDownloadable(), 404);

        return $document->download();
    }
}
