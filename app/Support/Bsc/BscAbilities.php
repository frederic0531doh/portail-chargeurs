<?php

namespace App\Support\Bsc;

use App\Enums\BscStatus;
use App\Models\BscRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Boutons proposés au chargeur : droit donné par la policy et statut du dossier. Bloc `actions` de l'API, et
 * écrans du portail. Chaque action refait ces contrôles.
 */
final class BscAbilities
{
    /** @return array{can_edit: bool, can_submit: bool, can_cancel: bool, can_pay: bool, can_download_pdf: bool, can_duplicate: bool} */
    public static function for(?User $user, BscRequest $bsc): array
    {
        $gate = Gate::forUser($user);

        return [
            'can_edit' => $bsc->isEditable() && $gate->allows('update', $bsc),
            'can_submit' => $bsc->status->canTransitionTo(BscStatus::Submitted) && $gate->allows('submit', $bsc),
            'can_cancel' => $bsc->status->canTransitionTo(BscStatus::Cancelled) && $gate->allows('cancel', $bsc),
            'can_pay' => $bsc->amountDue() !== null && $gate->allows('pay', $bsc),
            'can_download_pdf' => $bsc->status === BscStatus::Validated && $bsc->pdf_path !== null && $gate->allows('view', $bsc),
            'can_duplicate' => $bsc->status === BscStatus::Rejected && $gate->allows('duplicate', $bsc),
        ];
    }
}
