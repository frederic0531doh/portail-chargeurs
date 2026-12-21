<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Convoy\AcknowledgeConvoyAlert;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Models\Convoy;
use App\Models\ConvoyEvent;
use App\Models\Vehicle;
use App\Support\Admin\ConvoyAlertState;
use App\Support\Admin\QueueCounts;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** File « Alertes » des convois (arrêt prolongé, sortie de corridor), acquittées par l'OIC avec AcknowledgeConvoyAlert. */
class ConvoyAlertController extends Controller
{
    private const PER_PAGE = 25;

    /** Alertes acquittées en une fois, au plus. */
    public const BULK_LIMIT = 100;

    public function index(Request $request): View
    {
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $state = ConvoyAlertState::tryFrom($filter('etat')) ?? ConvoyAlertState::Pending;
        $convoy = $filter('convoi') === '' ? null : Convoy::query()->where('uuid', $filter('convoi'))->first();
        $scoped = fn (ConvoyAlertState $state) => $state->query()->when($convoy, fn (Builder $query) => $query->where('convoy_id', $convoy->getKey()));

        // À traiter : les plus anciennes d'abord ; acquittées : les plus récentes d'abord.
        $alerts = $scoped($state)->with(['convoy.organization', 'checkpoint', 'acknowledgedBy'])
            ->orderBy('occurred_at', $state === ConvoyAlertState::Pending ? 'asc' : 'desc')->orderBy('id')
            ->paginate(self::PER_PAGE);

        return view('admin.convoys.alerts', [
            'alerts' => $alerts,
            'state' => $state,
            'states' => ConvoyAlertState::cases(),
            'counts' => collect(ConvoyAlertState::cases())->mapWithKeys(fn (ConvoyAlertState $case) => [$case->value => $scoped($case)->count()])->all(),
            'convoy' => $convoy,
            'plates' => Vehicle::withTrashed()->whereIn('uuid', $alerts->getCollection()->map(fn (ConvoyEvent $alert) => $alert->data['vehicle'] ?? null)->filter()->unique())
                ->pluck('plate', 'uuid')->all(),
        ]);
    }

    public function acknowledge(Request $request, string $alert, AcknowledgeConvoyAlert $action): RedirectResponse
    {
        $event = ConvoyEvent::query()->whereHas('convoy')->findOrFail($alert);
        $response = $request->input('retour') === 'convoi'
            ? redirect()->route('admin.convoys.show', $event->convoy)
            : redirect()->route('admin.convoys.alerts.index');

        try {
            $action->handle($event, $request->user());
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        } finally {
            Cache::forget(QueueCounts::CACHE_KEY);
        }

        return $response->with('success', "Alerte « {$event->type->label()} » du convoi {$event->convoy->reference} acquittée.");
    }

    public function acknowledgeMany(Request $request, AcknowledgeConvoyAlert $action): RedirectResponse
    {
        $ids = $request->validate([
            'selection' => ['required', 'array', 'max:'.self::BULK_LIMIT],
            'selection.*' => ['integer'],
        ], ['selection.required' => 'Sélectionnez au moins une alerte.', 'selection.max' => 'Sélectionnez au plus '.self::BULK_LIMIT.' alertes à la fois.'])['selection'];

        $done = 0;
        $skipped = 0;

        foreach (ConvoyEvent::query()->whereHas('convoy')->whereKey(array_unique($ids))->orderBy('id')->get() as $event) {
            try {
                $action->handle($event, $request->user());
                $done++;
            } catch (PortailException) {
                $skipped++;
            }
        }

        Cache::forget(QueueCounts::CACHE_KEY);
        $response = redirect()->route('admin.convoys.alerts.index');

        if ($done === 0) {
            return $response->with('error', 'Aucune alerte acquittée : celles choisies ont déjà été traitées ou n’existent plus.');
        }

        $message = $done === 1 ? '1 alerte acquittée.' : "{$done} alertes acquittées.";

        return $response->with('success', $skipped === 0 ? $message : $message.' '.($skipped === 1 ? '1 était déjà traitée.' : "{$skipped} étaient déjà traitées."));
    }
}
