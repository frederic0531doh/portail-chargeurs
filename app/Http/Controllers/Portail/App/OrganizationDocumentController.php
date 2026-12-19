<?php

namespace App\Http\Controllers\Portail\App;

use App\Actions\Organization\AddOrganizationDocument;
use App\Actions\Organization\RemoveOrganizationDocument;
use App\Enums\OrganizationDocumentKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portail\Organization\ReplaceDocumentRequest;
use App\Http\Requests\Portail\Organization\StoreDocumentRequest;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Support\Files\PrivateFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pièces de vérification, toujours cherchées dans la structure de l'adresse. */
class OrganizationDocumentController extends Controller
{
    public function store(StoreDocumentRequest $request, Organization $organization, AddOrganizationDocument $add): RedirectResponse
    {
        $add->handle($organization, $request->user(), $request->enum('kind', OrganizationDocumentKind::class), $request->file('file'));

        return $this->done('document_added');
    }

    public function replace(ReplaceDocumentRequest $request, Organization $organization, OrganizationDocument $document, AddOrganizationDocument $add): RedirectResponse
    {
        $add->replace($document, $request->user(), $request->file('file'));

        return $this->done('document_replaced');
    }

    public function destroy(Request $request, Organization $organization, OrganizationDocument $document, RemoveOrganizationDocument $remove): RedirectResponse
    {
        $remove->handle($document, $request->user());

        return $this->done('document_removed');
    }

    /** Une adresse signée expirée ramène à la page, où un nouveau lien est prêt. */
    public function show(Request $request, Organization $organization, OrganizationDocument $document): StreamedResponse|RedirectResponse
    {
        Gate::authorize('view', $document);

        return $request->hasValidSignature()
            ? PrivateFile::download($document->path, $document->original_name)
            : to_route('app.organization')->with('error', __('portail.bsc.flash.link_expired'));
    }

    private function done(string $message): RedirectResponse
    {
        return to_route('app.organization')->with('success', __('portail.organization.flash.'.$message));
    }
}
