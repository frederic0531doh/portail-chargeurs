<?php

namespace App\Support\Bsc;

use App\Enums\BscDocumentKind;
use App\Enums\ReviewStatus;
use App\Models\BscDocument;
use App\Models\BscRequest;
use App\Models\ServiceRequirement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Pièces exigées pour un BSC : les exigences obligatoires de la fiche `bsc` rattachées à un type de pièce.
 * Une exigence sans type est encore [à fournir] par l'OIC : elle est citée, jamais contrôlée.
 */
class RequiredDocuments
{
    /** @var Collection<int, ServiceRequirement>|null */
    private ?Collection $requirements = null;

    /** @return list<BscDocumentKind> */
    public function kinds(): array
    {
        return $this->requirements()
            ->map(fn (ServiceRequirement $requirement) => BscDocumentKind::tryFrom((string) $requirement->document_kind))
            ->filter()->unique()->values()->all();
    }

    /** @return list<string> exigences que l'OIC n'a pas encore précisées */
    public function unspecified(): array
    {
        return $this->requirements()
            ->filter(fn (ServiceRequirement $requirement) => BscDocumentKind::tryFrom((string) $requirement->document_kind) === null)
            ->map(fn (ServiceRequirement $requirement) => $requirement->t('label'))->values()->all();
    }

    /** @return list<BscDocumentKind> pièces exigées absentes ; une pièce refusée compte comme absente */
    public function missing(BscRequest $bsc): array
    {
        return $this->without($bsc, fn (BscDocument $document) => $document->status !== ReviewStatus::Rejected);
    }

    /** @return list<BscDocumentKind> pièces exigées qu'aucun agent n'a encore acceptées */
    public function notAccepted(BscRequest $bsc): array
    {
        return $this->without($bsc, fn (BscDocument $document) => $document->status === ReviewStatus::Accepted);
    }

    /**
     * @param  callable(BscDocument): bool  $counts
     * @return list<BscDocumentKind>
     */
    private function without(BscRequest $bsc, callable $counts): array
    {
        $present = $bsc->documents->filter($counts)->pluck('kind');

        return array_values(array_filter($this->kinds(), fn (BscDocumentKind $kind) => ! $present->contains($kind)));
    }

    /** @return Collection<int, ServiceRequirement> */
    private function requirements(): Collection
    {
        // Une fiche dépubliée ne dispense pas des pièces.
        return $this->requirements ??= ServiceRequirement::query()->where('is_mandatory', true)
            ->whereHas('service', fn (Builder $query) => $query->withTrashed()->where('slug', 'bsc'))
            ->orderBy('id')->get();
    }
}
