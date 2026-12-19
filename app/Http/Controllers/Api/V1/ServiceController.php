<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListServicesRequest;
use App\Http\Resources\V1\ServiceDetailResource;
use App\Http\Resources\V1\ServiceResource;
use App\Models\Service;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ServiceController extends Controller
{
    /**
     * Les services publiés de l'OIC, dans l'ordre d'affichage.
     *
     * @unauthenticated
     */
    public function index(ListServicesRequest $request): AnonymousResourceCollection
    {
        $category = $request->validated('filter.category');

        return ServiceResource::collection(
            Service::query()->published()->when($category, fn ($query) => $query->where('category', $category))->get(),
        );
    }

    /**
     * Fiche complète : étapes, pièces à fournir, questions fréquentes et documents.
     *
     * @unauthenticated
     */
    public function show(string $slug): ServiceDetailResource
    {
        return new ServiceDetailResource(Service::query()->published()->where('slug', $slug)->with([
            'steps',
            'requirements',
            'faqs' => fn ($query) => $query->where('is_published', true),
            'documents' => fn ($query) => $query->where('is_published', true),
        ])->firstOrFail());
    }
}
