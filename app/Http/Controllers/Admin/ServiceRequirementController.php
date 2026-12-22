<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Service\SaveServiceRequirements;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Admin\Concerns\ReturnsToServiceSheet;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveServiceRequirementsRequest;
use App\Models\Service;
use App\Models\ServiceRequirement;
use App\Support\Admin\ServiceSheet;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Pièces à fournir d'une fiche (SaveServiceRequirements) : la liste complète, dans l'ordre de création. Une pièce dont le
 * type est contrôlé à la soumission (`document_kind`) n'est ni retirée ni rendue facultative : seuls ses libellés changent.
 */
class ServiceRequirementController extends Controller
{
    use ReturnsToServiceSheet;

    public function edit(Service $service): View
    {
        $requirements = $service->requirements()->get();

        return view('admin.services.requirements', [
            'service' => $service,
            'rows' => $requirements->map(fn (ServiceRequirement $requirement) => [
                'uuid' => $requirement->uuid,
                'label_fr' => $requirement->label_fr,
                'label_en' => $requirement->label_en,
                'is_mandatory' => $requirement->is_mandatory,
            ])->all(),
            'lockedKinds' => $requirements->filter(fn (ServiceRequirement $requirement) => $requirement->document_kind !== null)
                ->mapWithKeys(fn (ServiceRequirement $requirement) => [strtolower($requirement->uuid) => ServiceSheet::documentKindLabel($requirement)])
                ->all(),
        ]);
    }

    /** Refus `service.requirement_locked` : retour au formulaire, saisie gardée. */
    public function update(SaveServiceRequirementsRequest $request, Service $service, SaveServiceRequirements $action): RedirectResponse
    {
        try {
            $changed = $action->handle($service, $request->user(), $request->rows('requirements'));
        } catch (ActionRefused $e) {
            return redirect()->route('admin.services.requirements.edit', $service)->withInput()->with('error', $e->getMessage());
        }

        return $this->backToSheet($service, $changed, 'Pièces à fournir enregistrées.', 'pieces');
    }
}
