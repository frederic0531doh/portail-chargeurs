<?php

namespace App\Support\Admin;

use App\Enums\VerificationStatus;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\StatusHistory;
use Carbon\CarbonInterface;

/** Structure déjà vérifiée, revenue en vérification parce qu'une information contrôlée a changé. */
final readonly class OrganizationReopening
{
    /** @param  list<string>  $fields  colonnes de Organization::CONTROLLED modifiées */
    private function __construct(public CarbonInterface $at, public array $fields) {}

    /** Null si la structure n'attend pas une nouvelle vérification. Charger `statusHistories`, les plus récents d'abord. */
    public static function of(Organization $organization): ?self
    {
        if ($organization->verification_status !== VerificationStatus::Pending) {
            return null;
        }

        $reopened = $organization->statusHistories
            ->takeUntil(fn (StatusHistory $history) => $history->to === VerificationStatus::Verified->value)
            ->first(fn (StatusHistory $history) => $history->from === VerificationStatus::Verified->value);

        if ($reopened === null) {
            return null;
        }

        $fields = ActivityLog::query()->whereMorphedTo('subject', $organization)->where('action', OrganizationEvent::Updated)
            ->where('created_at', '>=', $reopened->created_at)->get()
            ->flatMap(fn (ActivityLog $log) => (array) ($log->changes['fields'] ?? []))->all();

        return new self($reopened->created_at, array_values(array_intersect(Organization::CONTROLLED, $fields)));
    }

    public function changed(string $field): bool
    {
        return in_array($field, $this->fields, true);
    }

    /** Pièce contrôlée sur les anciennes informations : sa décision reste enregistrée, mais elle est à relire. */
    public function predates(OrganizationDocument $document): bool
    {
        return $document->reviewed_at !== null && $document->reviewed_at->lessThan($this->at);
    }
}
