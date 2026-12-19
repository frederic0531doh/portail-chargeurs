<?php

namespace App\Support\Admin;

use App\Enums\Contracts\Status;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Bouton du panneau d'actions (<x-admin.action-panel>). Sa disponibilité vient de la policy et du cycle de
 * vie du domaine ; l'action métier appelée par l'URL refait toujours les mêmes contrôles.
 */
final readonly class RecordAction
{
    private function __construct(
        public string $key,
        public string $label,
        public string $url,
        public string $style,
        public bool $needsReason,
        public ?string $confirm,
        public bool $available,
        public string $reasonHint = 'communiqué au chargeur',
    ) {}

    /**
     * Changement de statut.
     *
     * @param  string  $key  identifiant unique dans la page (modale, retour de validation)
     * @param  string  $style  `primary`, `success`, `warning`, `error` ou `neutral`
     * @param  bool  $reason  motif obligatoire, envoyé dans le champ `reason`
     * @param  string|null  $confirm  question posée avant l'envoi
     * @param  list<Status>  $from  statuts de départ, si plusieurs actions mènent au même statut
     */
    public static function transition(
        string $key,
        string $label,
        string $url,
        Model $record,
        string $ability,
        Status $to,
        string $style = 'primary',
        bool $reason = false,
        ?string $confirm = null,
        array $from = [],
    ): self {
        $current = $record->currentStatus();
        $available = $current->canTransitionTo($to)
            && ($from === [] || in_array($current, $from, true))
            && Gate::allows($ability, $record);

        return new self($key, $label, $url, $style, $reason, $confirm, $available);
    }

    /**
     * Action sans changement de statut (assignation, note interne…).
     *
     * @param  string  $reasonHint  destinataire du motif, affiché à côté du champ
     */
    public static function permitted(
        string $key,
        string $label,
        string $url,
        Model $record,
        string $ability,
        string $style = 'neutral',
        bool $reason = false,
        ?string $confirm = null,
        string $reasonHint = 'communiqué au chargeur',
    ): self {
        return new self($key, $label, $url, $style, $reason, $confirm, Gate::allows($ability, $record), $reasonHint);
    }

    public function needsDialog(): bool
    {
        return $this->needsReason || $this->confirm !== null;
    }
}
