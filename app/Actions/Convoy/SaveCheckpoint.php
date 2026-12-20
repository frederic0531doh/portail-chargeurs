<?php

namespace App\Actions\Convoy;

use App\Enums\CheckpointKind;
use App\Models\Checkpoint;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Crée (sans point existant) ou modifie un point de contrôle ou une zone. Réservé à l'OIC. */
class SaveCheckpoint
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::enum(CheckpointKind::class)],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'between:10,100000'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function handle(?Checkpoint $checkpoint, array $data, User $by): Checkpoint
    {
        $checkpoint === null
            ? Gate::forUser($by)->authorize('create', Checkpoint::class)
            : Gate::forUser($by)->authorize('update', $checkpoint);
        $data = Validator::make($data, self::rules())->validate();

        return DB::transaction(function () use ($checkpoint, $data, $by) {
            $checkpoint ??= new Checkpoint;
            $created = ! $checkpoint->exists;
            $checkpoint->fill($data);
            $fields = array_keys($checkpoint->getDirty());
            $checkpoint->save();
            $checkpoint->logActivity($created ? 'checkpoint.created' : 'checkpoint.updated', $created ? [] : ['fields' => $fields], $by);

            return $checkpoint;
        });
    }
}
