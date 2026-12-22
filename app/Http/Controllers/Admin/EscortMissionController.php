<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Field\FinishEscortMission;
use App\Actions\Field\StartEscortMission;
use App\Actions\Field\UpdateEscortMission;
use App\Enums\EscortMissionStatus;
use App\Enums\FieldRequestType;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FinishEscortMissionRequest;
use App\Http\Requests\Admin\UpdateEscortMissionRequest;
use App\Models\EscortMission;
use App\Support\Admin\FieldQueue;
use App\Support\Admin\FreightRegister;
use App\Support\Admin\QueueCounts;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** Escorte : planning de la semaine et mission d'une demande confirmée (équipe, départ, fin et rapport). */
class EscortMissionController extends Controller
{
    /** Missions de la semaine choisie (`?semaine=AAAA-MM-JJ`, n'importe quel jour), du lundi au dimanche, heure d'Abidjan. */
    public function planning(Request $request): View
    {
        $day = is_string($value = $request->query('semaine')) ? FreightRegister::day($value) : null;
        $monday = ($day ?? now(config('portail.timezone'))->toImmutable())->startOfWeek();
        $sunday = $monday->addWeek();

        $missions = EscortMission::query()
            ->with('fieldRequest.organization')
            ->whereNot('status', EscortMissionStatus::Cancelled)
            ->whereBetween('departure_at', [$monday->utc(), $sunday->utc()->subSecond()])
            ->orderBy('departure_at')->orderBy('id')->get()
            ->groupBy(fn (EscortMission $mission) => $mission->departure_at->clone()->tz(config('portail.timezone'))->format('Y-m-d'));

        return view('admin.field.planning', [
            'monday' => $monday,
            'days' => collect(range(0, 6))->map(fn (int $offset) => $monday->addDays($offset)),
            'missions' => $missions,
            'undated' => EscortMission::query()->with('fieldRequest.organization')->whereNull('departure_at')
                ->whereIn('status', [EscortMissionStatus::Planned, EscortMissionStatus::InProgress])->orderBy('id')->get(),
        ]);
    }

    public function update(UpdateEscortMissionRequest $request, string $fieldRequest, UpdateEscortMission $action): RedirectResponse
    {
        return $this->run($fieldRequest, function (EscortMission $mission) use ($request, $action) {
            try {
                $action->handle($mission, $request->user(), $request->mission());
            } catch (ValidationException $e) {
                throw $e->errorBag('mission');
            }
        }, 'Mission d’escorte enregistrée.');
    }

    public function start(Request $request, string $fieldRequest, StartEscortMission $action): RedirectResponse
    {
        return $this->run($fieldRequest, fn (EscortMission $mission) => $action->handle($mission, $request->user()), 'Départ de l’escorte enregistré.');
    }

    public function finish(FinishEscortMissionRequest $request, string $fieldRequest, FinishEscortMission $action): RedirectResponse
    {
        return $this->run($fieldRequest, fn (EscortMission $mission) => $action->handle($mission, $request->user(), $request->report()),
            'Mission terminée : la demande d’escorte est réalisée. Le chargeur en est prévenu.');
    }

    /** @param  callable(EscortMission): mixed  $action */
    private function run(string $uuid, callable $action, string $success): RedirectResponse
    {
        $field = FieldQueue::received(FieldRequestType::Escort)->where('uuid', $uuid)->firstOrFail();
        $response = redirect()->route('admin.field.show', $field)->withFragment('mission');
        $mission = $field->escortMission()->first();

        if ($mission === null) {
            return $response->with('error', __('domain.field_request_not_confirmed', ['status' => $field->status->label()]));
        }

        try {
            $action($mission);
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        Cache::forget(QueueCounts::CACHE_KEY);

        return $response->with('success', $success);
    }
}
