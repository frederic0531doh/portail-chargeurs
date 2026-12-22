<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Service\DeleteFaq;
use App\Actions\Service\PublishFaq;
use App\Actions\Service\ReorderFaqs;
use App\Actions\Service\SaveFaq;
use App\Actions\Service\UnpublishFaq;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Admin\Concerns\ReturnsToServiceSheet;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveFaqRequest;
use App\Models\Faq;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Questions fréquentes d'une fiche (SaveFaq, DeleteFaq, ReorderFaqs, PublishFaq, UnpublishFaq). Une nouvelle question est
 * masquée et placée à la suite ; elle ne se publie que complète en français (Faq::isAnswered('fr')).
 */
class ServiceFaqController extends Controller
{
    use ReturnsToServiceSheet;

    public function create(Service $service): View
    {
        return view('admin.services.faq', ['service' => $service, 'faq' => null]);
    }

    public function store(SaveFaqRequest $request, Service $service, SaveFaq $action): RedirectResponse
    {
        $action->handle(null, $request->user(), $request->validated(), $service);

        return $this->backToSheet($service, true, 'Question ajoutée, masquée jusqu’à sa publication.', 'questions');
    }

    public function edit(Service $service, Faq $faq): View
    {
        return view('admin.services.faq', ['service' => $service, 'faq' => $faq]);
    }

    public function update(SaveFaqRequest $request, Service $service, Faq $faq, SaveFaq $action): RedirectResponse
    {
        $before = $faq->only(array_keys(SaveFaq::rules()));
        $faq = $action->handle($faq, $request->user(), $request->validated());

        return $this->backToSheet($service, $faq->only(array_keys(SaveFaq::rules())) !== $before, 'Question enregistrée.', 'questions');
    }

    public function destroy(Request $request, Service $service, Faq $faq, DeleteFaq $action): RedirectResponse
    {
        $action->handle($faq, $request->user());

        return $this->backToSheet($service, true, 'Question retirée.', 'questions');
    }

    /** Liste complète des `uuid` des questions de la fiche, dans le nouvel ordre. */
    public function reorder(Request $request, Service $service, ReorderFaqs $action): RedirectResponse
    {
        return $this->backToSheet($service, $action->handle($service, $request->user(), $request->input('uuids', [])), 'Ordre des questions enregistré.', 'questions');
    }

    /** Refus `faq.not_answered` : question ou réponse française incomplète. */
    public function publish(Request $request, Service $service, Faq $faq, PublishFaq $action): RedirectResponse
    {
        try {
            $changed = $action->handle($faq, $request->user());
        } catch (ActionRefused $e) {
            return $this->refusedOnSheet($service, $e->getMessage(), 'questions');
        }

        return $this->backToSheet($service, $changed, 'Question publiée.', 'questions');
    }

    public function unpublish(Request $request, Service $service, Faq $faq, UnpublishFaq $action): RedirectResponse
    {
        return $this->backToSheet($service, $action->handle($faq, $request->user()), 'Question masquée.', 'questions');
    }
}
