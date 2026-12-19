<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SearchRequest;
use App\Http\Resources\V1\ShipperFileResource;
use App\Support\Shipper\Files;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SearchController extends Controller
{
    /** Dossiers de la structure active dont la référence ou l'objet contient chaque mot de `q` (20 au plus). */
    public function __invoke(SearchRequest $request): AnonymousResourceCollection
    {
        $files = (new Files($request->user()->currentOrganization()))->search($request->validated('q'));

        return ShipperFileResource::collection($files->take(Files::SEARCH_LIMIT))
            ->additional(['meta' => ['truncated' => $files->count() > Files::SEARCH_LIMIT]]);
    }
}
