<?php

namespace App\Actions\Notice;

use App\Actions\Notice\Concerns\ValidatesNotice;
use App\Models\Notice;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Modifie un avis, publié ou non. Champs absents : inchangés. La période est contrôlée avec les dates actuelles de
 * l'avis. Un avis déjà envoyé en notification push n'est pas renvoyé.
 */
class UpdateNotice
{
    use ValidatesNotice;

    /** Champs dont la valeur avant et après est journalisée (aucun texte d'avis). */
    private const LOGGED_VALUES = ['kind', 'starts_at', 'ends_at'];

    /**
     * @param  array<string, mixed>  $data  champs de rules() ; les autres sont ignorés
     * @return bool faux si rien n'a changé
     */
    public function handle(Notice $notice, User $by, array $data): bool
    {
        Gate::forUser($by)->authorize('update', $notice);
        $data = $this->validated($data, partial: true, notice: $notice);

        return DB::transaction(function () use ($notice, $by, $data) {
            $before = $this->loggedValues($notice);
            $notice->fill($data);
            $fields = array_keys($notice->getDirty());

            if ($fields === []) {
                return false;
            }

            $notice->save();
            $after = $this->loggedValues($notice);
            $logged = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)));
            $changes = ['fields' => $fields];

            if ($logged !== []) {
                $changes['before'] = array_intersect_key($before, array_flip($logged));
                $changes['after'] = array_intersect_key($after, array_flip($logged));
            }

            $notice->logActivity('notice.updated', $changes, $by);

            return true;
        });
    }

    /** @return array<string, string|null> */
    private function loggedValues(Notice $notice): array
    {
        return collect(self::LOGGED_VALUES)->mapWithKeys(fn (string $field) => [$field => match (true) {
            $notice->{$field} instanceof BackedEnum => (string) $notice->{$field}->value,
            $notice->{$field} instanceof DateTimeInterface => $notice->{$field}->format(DATE_ATOM),
            default => $notice->{$field},
        }])->all();
    }
}
