<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TransportMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Observatory\ListIndicatorRequest;
use App\Http\Requests\Api\V1\Observatory\ListPublicationRequest;
use App\Http\Resources\V1\ObservatoryPublicationResource;
use App\Http\Resources\V1\SeminarSessionResource;
use App\Models\ObservatoryPublication;
use App\Support\Observatory\IndicatorSeries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Observatoire des Transports et de la Logistique, sans jeton obligatoire : publications publiques pour tous, et
 * réservées pour un chargeur connecté (jeton envoyé, e-mail vérifié) ; indicateurs libres d'accès.
 */
class ObservatoryController extends Controller
{
    /** Publications parues. Filtre `filter[kind]`. */
    public function publications(ListPublicationRequest $request): AnonymousResourceCollection
    {
        $query = ObservatoryPublication::query()->visibleTo(SeminarSessionResource::reader($request));

        if ($kind = $request->validated('filter.kind')) {
            $query->where('kind', $kind);
        }

        return ObservatoryPublicationResource::collection($request->paginate($query));
    }

    /** Fichier PDF, par l'adresse signée de `download_url` ; une publication réservée demande le jeton. */
    public function download(Request $request, ObservatoryPublication $publication): StreamedResponse
    {
        Gate::forUser(SeminarSessionResource::reader($request))->authorize('view', $publication);

        return $publication->download();
    }

    /** Séries par mode et par indicateur. Filtres `filter[mode]`, `filter[key]`, `filter[from]` et `filter[to]` (AAAA-MM). */
    public function indicators(ListIndicatorRequest $request): JsonResponse
    {
        $mode = $request->validated('filter.mode');
        $series = IndicatorSeries::get(
            $mode ? TransportMode::from($mode) : null,
            $request->validated('filter.key'),
            $request->validated('filter.from'),
            $request->validated('filter.to'),
        );

        return response()->json(['data' => $series->map(fn (array $serie) => [
            ...$serie,
            'mode' => $serie['mode']->value,
            'mode_label' => $serie['mode']->label(),
        ])->all()]);
    }
}
