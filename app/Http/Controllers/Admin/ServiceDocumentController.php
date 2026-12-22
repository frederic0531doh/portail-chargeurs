<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Service\LinkServiceDocument;
use App\Actions\Service\UnlinkServiceDocument;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Admin\Concerns\ReturnsToServiceSheet;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LinkServiceDocumentRequest;
use App\Models\Document;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Documents liés à une fiche (LinkServiceDocument, UnlinkServiceDocument) : un document existant sans fiche se rattache,
 * un document lié se détache. Ni le fichier ni sa publication ne changent ; le dépôt relève du module Documents.
 */
class ServiceDocumentController extends Controller
{
    use ReturnsToServiceSheet;

    public function store(LinkServiceDocumentRequest $request, Service $service, LinkServiceDocument $action): RedirectResponse
    {
        $document = Document::query()->where('uuid', $request->validated('document'))->firstOrFail();

        try {
            $changed = $action->handle($service, $document, $request->user());
        } catch (ActionRefused $e) {
            return $this->refusedOnSheet($service, $e->getMessage(), 'documents');
        }

        return $this->backToSheet($service, $changed, 'Document « '.$document->title_fr.' » lié à la fiche.', 'documents');
    }

    public function destroy(Request $request, Service $service, Document $document, UnlinkServiceDocument $action): RedirectResponse
    {
        $changed = $action->handle($service, $document, $request->user());

        return $this->backToSheet($service, $changed, 'Document « '.$document->title_fr.' » détaché de la fiche. Il reste dans la bibliothèque des documents.', 'documents');
    }
}
