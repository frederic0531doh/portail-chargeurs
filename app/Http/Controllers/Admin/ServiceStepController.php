<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Service\SaveServiceSteps;
use App\Http\Controllers\Admin\Concerns\ReturnsToServiceSheet;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveServiceStepsRequest;
use App\Models\Service;
use App\Models\ServiceStep;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** Étapes « Comment l'obtenir » d'une fiche (SaveServiceSteps) : la liste ordonnée complète, éditée à l'écran. */
class ServiceStepController extends Controller
{
    use ReturnsToServiceSheet;

    public function edit(Service $service): View
    {
        return view('admin.services.steps', [
            'service' => $service,
            'rows' => $service->steps()->get()->map(fn (ServiceStep $step) => [
                'uuid' => $step->uuid,
                'title_fr' => $step->title_fr,
                'title_en' => $step->title_en,
                'text_fr' => $step->text_fr,
                'text_en' => $step->text_en,
                'requires_account' => $step->requires_account,
            ])->all(),
        ]);
    }

    public function update(SaveServiceStepsRequest $request, Service $service, SaveServiceSteps $action): RedirectResponse
    {
        $changed = $action->handle($service, $request->user(), $request->rows('steps'));

        return $this->backToSheet($service, $changed, 'Étapes de la fiche enregistrées.', 'etapes');
    }
}
