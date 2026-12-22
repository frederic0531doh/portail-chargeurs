<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\Service;
use Illuminate\Http\RedirectResponse;

/** Après une écriture sur une fiche service : retour à la fiche, à la rubrique concernée. */
trait ReturnsToServiceSheet
{
    /** Message de succès, ou « Aucune modification » si l'action n'a rien changé. */
    private function backToSheet(Service $service, bool $changed, string $message, ?string $section = null): RedirectResponse
    {
        $response = redirect()->route('admin.services.show', $service)
            ->with($changed ? 'success' : 'info', $changed ? $message : 'Aucune modification.');

        return $section ? $response->withFragment($section) : $response;
    }

    /** Refus métier (ActionRefused) : retour à la fiche, à la rubrique concernée, avec le message. */
    private function refusedOnSheet(Service $service, string $message, ?string $section = null): RedirectResponse
    {
        $response = redirect()->route('admin.services.show', $service)->with('error', $message);

        return $section ? $response->withFragment($section) : $response;
    }
}
