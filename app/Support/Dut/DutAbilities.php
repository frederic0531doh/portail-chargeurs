<?php

namespace App\Support\Dut;

use App\Enums\DutStatus;
use App\Models\DutDocument;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Boutons proposés au chargeur : droit donné par la policy et statut du DUT. Bloc `actions` de l'API, et écrans du
 * portail. Chaque action refait ces contrôles.
 */
final class DutAbilities
{
    /** @return array{can_edit: bool, can_issue: bool, can_cancel: bool, can_depart: bool, can_deliver: bool, can_download_pdf: bool} */
    public static function for(?User $user, DutDocument $dut): array
    {
        $gate = Gate::forUser($user);

        return [
            'can_edit' => $dut->isEditable() && $gate->allows('update', $dut),
            'can_issue' => $dut->status->canTransitionTo(DutStatus::Issued) && $gate->allows('issue', $dut),
            'can_cancel' => $dut->status->canTransitionTo(DutStatus::Cancelled) && $gate->allows('cancel', $dut),
            'can_depart' => $dut->status->canTransitionTo(DutStatus::InTransit) && $gate->allows('track', $dut),
            'can_deliver' => $dut->status->canTransitionTo(DutStatus::Delivered) && $gate->allows('track', $dut),
            'can_download_pdf' => $dut->hasPdf() && $dut->pdf_path !== null && $gate->allows('view', $dut),
        ];
    }
}
