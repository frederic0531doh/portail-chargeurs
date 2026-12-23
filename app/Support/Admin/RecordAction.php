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
        public ?string $reasonHelp = null,
        public ?string $warning = null,
        /** @var array<string, string> champs cachés envoyés avec la décision */
        public array $fields = [],
        public ?string $form = null,
        /** @var array<string, mixed> */
        public array $formData = [],
        public string $dismiss = 'Annuler',
        public int $reasonMax = 2000,
    ) {}

    /**
     * Changement de statut.
     *
     * @param  string  $key  identifiant unique dans la page (modale, retour de validation)
     * @param  string  $style  `primary`, `success`, `warning`, `error` ou `neutral`
     * @param  bool  $reason  motif obligatoire, envoyé dans le champ `reason`
     * @param  string|null  $confirm  question posée avant l'envoi
     * @param  list<Status>  $from  statuts de départ, si plusieurs actions mènent au même statut
     * @param  string  $reasonHint  destinataire du motif, affiché à côté du champ
     * @param  string|null  $reasonHelp  aide affichée sous le champ du motif
     * @param  string|null  $warning  avertissement mis en valeur dans la confirmation
     * @param  array<string, string>  $fields  champs cachés envoyés avec la décision
     * @param  string|null  $form  vue des champs propres à cette action, ajoutés dans la modale ; elle reçoit `action` et `formData`
     * @param  array<string, mixed>  $formData
     * @param  string  $dismiss  bouton qui ferme la modale, à changer si la décision est elle-même une annulation
     * @param  int  $reasonMax  longueur maximale du motif, celle de la règle de l'action métier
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
        string $reasonHint = 'communiqué au chargeur',
        ?string $reasonHelp = null,
        ?string $warning = null,
        array $fields = [],
        ?string $form = null,
        array $formData = [],
        string $dismiss = 'Annuler',
        int $reasonMax = 2000,
    ): self {
        $current = $record->currentStatus();
        $available = $current->canTransitionTo($to)
            && ($from === [] || in_array($current, $from, true))
            && Gate::allows($ability, $record);

        return new self($key, $label, $url, $style, $reason, $confirm, $available, $reasonHint, $reasonHelp, $warning, $fields, $form, $formData, $dismiss, $reasonMax);
    }

    /**
     * Action sans changement de statut (assignation, note interne…).
     *
     * @param  string  $reasonHint  destinataire du motif, affiché à côté du champ
     * @param  string|null  $form  vue des champs propres à cette action, ajoutés dans la modale ; elle reçoit `action` et `formData`
     * @param  array<string, mixed>  $formData
     * @param  array<string, string>  $fields  champs cachés envoyés avec la décision
     * @param  array<int, mixed>|null  $arguments  arguments de la permission, si ce n'est pas le dossier lui-même
     *                                             (`[ShipperCard::class, $organization]`)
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
        ?string $form = null,
        array $formData = [],
        ?string $reasonHelp = null,
        ?string $warning = null,
        array $fields = [],
        string $dismiss = 'Annuler',
        int $reasonMax = 2000,
        ?array $arguments = null,
    ): self {
        return new self($key, $label, $url, $style, $reason, $confirm, Gate::allows($ability, $arguments ?? $record), $reasonHint, $reasonHelp, $warning,
            $fields, $form, $formData, $dismiss, $reasonMax);
    }

    public function needsDialog(): bool
    {
        return $this->needsReason || $this->confirm !== null || $this->warning !== null || $this->fields !== [] || $this->form !== null;
    }
}
