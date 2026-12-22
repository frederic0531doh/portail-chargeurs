<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Field\AddWarehouseLot;
use App\Actions\Field\ReleaseWarehouseLot;
use App\Enums\FieldRequestType;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AddWarehouseLotRequest;
use App\Http\Requests\Admin\ReleaseWarehouseLotRequest;
use App\Models\FieldRequest;
use App\Models\WarehouseLot;
use App\Support\Admin\FieldQueue;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Entrepôt réel sous douane : lots en stock, entrées (AddWarehouseLot) et sorties fractionnées (ReleaseWarehouseLot). */
class WarehouseLotController extends Controller
{
    private const PER_PAGE = 50;

    /** Valeur de `?etat=` pour les lots entièrement sortis. */
    public const RELEASED = 'sortis';

    public function index(Request $request): View
    {
        $released = $request->query('etat') === self::RELEASED;
        $lots = WarehouseLot::query()
            ->whereHas('fieldRequest', fn (Builder $query) => $query->where('type', FieldRequestType::BondedWarehouse))
            ->with('fieldRequest.organization')
            ->when($released, fn (Builder $query) => $query->whereNotNull('released_at')->latest('released_at'),
                fn (Builder $query) => $query->whereNull('released_at')->orderBy('entered_at'))
            ->orderBy('id')
            ->paginate(self::PER_PAGE);

        return view('admin.field.lots', [
            'lots' => $lots,
            'released' => $released,
            'counts' => [
                'stock' => WarehouseLot::query()->whereNull('released_at')->count(),
                'released' => WarehouseLot::query()->whereNotNull('released_at')->count(),
            ],
        ]);
    }

    public function store(AddWarehouseLotRequest $request, string $fieldRequest, AddWarehouseLot $action): RedirectResponse
    {
        $field = $this->find($fieldRequest);
        $response = redirect()->route('admin.field.show', $field)->withFragment('lots');

        try {
            $lot = $action->handle($field, $request->user(), $request->lot());
        } catch (ValidationException $e) {
            throw $e->errorBag('lot');
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        return $response->with('success', "Lot « {$lot->description} » enregistré en entrepôt.");
    }

    public function release(ReleaseWarehouseLotRequest $request, string $fieldRequest, string $lot, ReleaseWarehouseLot $action): RedirectResponse
    {
        $field = $this->find($fieldRequest);
        $lot = $field->warehouseLots()->where('uuid', $lot)->firstOrFail();
        $response = redirect()->route('admin.field.show', $field)->withFragment('lots');

        try {
            $lot = $action->handle($lot, $request->user(), $request->batch());
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        return $response->with('success', $lot->isReleased()
            ? "Dernière sortie enregistrée : le lot « {$lot->description} » est entièrement sorti."
            : "Sortie enregistrée pour le lot « {$lot->description} ».");
    }

    private function find(string $uuid): FieldRequest
    {
        return FieldQueue::received()->where('uuid', $uuid)->firstOrFail();
    }
}
