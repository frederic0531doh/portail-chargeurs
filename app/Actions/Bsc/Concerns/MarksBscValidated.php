<?php

namespace App\Actions\Bsc\Concerns;

use App\Enums\GuceStatus;

trait MarksBscValidated
{
    /**
     * Colonnes écrites avec le statut `validated`, sans frais ou après paiement.
     *
     * @return array<string, mixed>
     */
    private function validatedAttributes(?int $agentId): array
    {
        return ['validated_at' => now(), 'validated_by' => $agentId, 'guce_status' => GuceStatus::Pending];
    }
}
