<?php

namespace App\Actions\Observatory;

use App\Actions\Observatory\Concerns\LocksPublication;
use App\Actions\Observatory\Concerns\ValidatesPublication;
use App\Models\ObservatoryPublication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Modifie les textes, le type, la date affichée ou la visibilité d'une publication. Champs absents : inchangés. */
class UpdatePublication
{
    use LocksPublication, ValidatesPublication;

    /** Champs dont la valeur avant et après est journalisée (aucun texte). */
    private const LOGGED_VALUES = ['kind', 'is_public'];

    /**
     * @param  array<string, mixed>  $data  champs de rules() sans fichier ; les autres sont ignorés
     * @return bool faux si rien n'a changé
     */
    public function handle(ObservatoryPublication $publication, User $by, array $data): bool
    {
        Gate::forUser($by)->authorize('update', $publication);
        $data = $this->validated($data, partial: true);

        return DB::transaction(function () use ($publication, $by, $data) {
            $this->lock($publication);
            $before = $this->loggedValues($publication);
            $publication->fill($data);
            $fields = array_keys($publication->getDirty());

            if ($fields === []) {
                return false;
            }

            $publication->save();
            $after = $this->loggedValues($publication);
            $changed = array_keys(array_diff_assoc(array_map('json_encode', $after), array_map('json_encode', $before)));
            $changes = ['fields' => $fields];

            if ($changed !== []) {
                $changes['before'] = array_intersect_key($before, array_flip($changed));
                $changes['after'] = array_intersect_key($after, array_flip($changed));
            }

            $publication->logActivity('observatory_publication.updated', $changes, $by);

            return true;
        });
    }

    /** @return array{kind: string, is_public: bool} */
    private function loggedValues(ObservatoryPublication $publication): array
    {
        return ['kind' => $publication->kind->value, 'is_public' => (bool) $publication->is_public];
    }
}
