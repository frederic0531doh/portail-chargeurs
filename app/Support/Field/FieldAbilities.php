<?php

namespace App\Support\Field;

use App\Enums\FieldRequestStatus;
use App\Models\FieldRequest;
use App\Models\User;
use App\Support\Payment\PaymentRefunds;
use Illuminate\Support\Facades\Gate;

/**
 * Boutons proposés au chargeur : droit donné par la policy et statut de la demande. Bloc `actions` de l'API, et écrans
 * du portail. Chaque action refait ces contrôles (date, prestation commencée, paiement).
 */
final class FieldAbilities
{
    /** @return array{can_edit: bool, can_submit: bool, can_cancel: bool, can_pay: bool} */
    public static function for(?User $user, FieldRequest $request): array
    {
        $gate = Gate::forUser($user);

        return [
            'can_edit' => $request->isEditable() && $gate->allows('update', $request),
            'can_submit' => $request->status->canTransitionTo(FieldRequestStatus::Submitted) && $gate->allows('submit', $request),
            'can_cancel' => $request->status->canTransitionTo(FieldRequestStatus::Cancelled)
                && ($request->status === FieldRequestStatus::Draft || (! $request->isPastDue() && ! $request->isPaid()))
                && $gate->allows('cancel', $request),
            'can_pay' => $request->amountDue() !== null && ! $request->isPaid() && ! PaymentRefunds::blocks($request) && $gate->allows('pay', $request),
        ];
    }
}
