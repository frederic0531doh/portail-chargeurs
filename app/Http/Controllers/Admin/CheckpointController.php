<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Convoy\SaveCheckpoint;
use App\Enums\CheckpointKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCheckpointRequest;
use App\Models\Checkpoint;
use App\Models\Convoy;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Points de contrôle et zones (geofencing) : passages détectés et zones de destination des convois (SaveCheckpoint). */
class CheckpointController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $kind = is_string($value = $request->query('type')) ? CheckpointKind::tryFrom($value) : null;
        $checkpoints = Checkpoint::query()->when($kind, fn (Builder $query) => $query->where('kind', $kind))->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE);

        return view('admin.convoys.checkpoints.index', [
            'checkpoints' => $checkpoints,
            'kind' => $kind,
            'kinds' => CheckpointKind::options(),
            // Convois en cours qui attendent leur arrivée dans cette zone.
            'destinations' => Convoy::query()->active()->whereIn('destination_checkpoint_id', $checkpoints->getCollection()->modelKeys())
                ->toBase()->groupBy('destination_checkpoint_id')->selectRaw('destination_checkpoint_id, count(*) as total')->pluck('total', 'destination_checkpoint_id')->all(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Checkpoint::class);

        return view('admin.convoys.checkpoints.form', ['checkpoint' => null, 'kinds' => CheckpointKind::options(), 'activeConvoys' => 0]);
    }

    public function store(SaveCheckpointRequest $request, SaveCheckpoint $action): RedirectResponse
    {
        $checkpoint = $action->handle(null, $request->validated(), $request->user());

        return redirect()->route('admin.convoys.checkpoints.index')->with('success', "Point « {$checkpoint->name} » créé.");
    }

    public function edit(string $checkpoint): View
    {
        $checkpoint = $this->find($checkpoint);
        Gate::authorize('update', $checkpoint);

        return view('admin.convoys.checkpoints.form', [
            'checkpoint' => $checkpoint,
            'kinds' => CheckpointKind::options(),
            'activeConvoys' => Convoy::query()->active()->where('destination_checkpoint_id', $checkpoint->getKey())->count(),
        ]);
    }

    public function update(SaveCheckpointRequest $request, string $checkpoint, SaveCheckpoint $action): RedirectResponse
    {
        $checkpoint = $action->handle($this->find($checkpoint), $request->validated(), $request->user());

        return redirect()->route('admin.convoys.checkpoints.index')->with('success', "Point « {$checkpoint->name} » enregistré.");
    }

    private function find(string $uuid): Checkpoint
    {
        return Checkpoint::query()->where('uuid', $uuid)->firstOrFail();
    }
}
