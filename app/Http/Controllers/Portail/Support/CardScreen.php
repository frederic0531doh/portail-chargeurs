<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\OrganizationDocumentKind;
use App\Enums\OrganizationRole;
use App\Enums\PaymentStatus;
use App\Enums\ReviewStatus;
use App\Enums\VerificationStatus;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\ShipperCard;
use App\Models\User;
use App\Support\DisplayDate;
use App\Support\Files\PrivateFile;
use App\Support\ShipperCard\CardAbilities;
use Illuminate\Support\Facades\URL;

/**
 * Carte du chargeur de l'espace chargeur (App-CarteChargeur.dc.html) : lecture seule. Les droits viennent de
 * ShipperCardPolicy et CardAbilities ; l'état affiché, de la carte telle qu'enregistrée.
 */
class CardScreen
{
    /** État de l'écran : `none` (aucune carte), `pending`, `active`, `expiring`, `expired`, `suspended` ou `refused`. */
    public function state(?ShipperCard $card): string
    {
        return $card === null ? 'none' : $card->status->value;
    }

    /** Validité imprimée sur le visuel : « valide jusqu’au … », « échue le … », ou la mention de l'émission à venir. */
    public function validity(?ShipperCard $card): string
    {
        $date = DisplayDate::format($card?->expires_at);

        return match (true) {
            $date === null => __('portail.card.visual.no_validity'),
            $card->isValid() => __('portail.card.visual.valid_until', ['date' => $date]),
            default => __('portail.card.visual.expired_on', ['date' => $date]),
        };
    }

    /** « 42 jours », « Dernier jour » ou « Échue depuis 3 jours » ; null avant l'émission ou pendant une suspension. */
    public function daysLeft(ShipperCard $card): ?string
    {
        $days = $card->daysLeft();

        return match (true) {
            $days === null || ! $card->isIssued() => null,
            $days >= 0 && $card->isValid() => trans_choice('portail.card.days', $days),
            $days < 0 => trans_choice('portail.card.days_past', -$days),
            default => null,
        };
    }

    /** Pièces de la structure acceptées par l'OIC, comme « NCC, RCCM vérifiés ». */
    public function documents(Organization $organization): string
    {
        $kinds = $organization->documents()->where('status', ReviewStatus::Accepted)->pluck('kind')->unique()
            ->map(fn (OrganizationDocumentKind $kind) => __('portail.card.doc_short.'.$kind->value))->values()->all();

        return $kinds === [] ? __('portail.card.fields.documents_none') : __('portail.card.fields.documents_verified', ['list' => implode(', ', $kinds)]);
    }

    /**
     * Pourquoi cet utilisateur ne peut ni demander, ni renouveler, ni payer ; vide s'il le peut. `$subject` : `card`
     * (carte du chargeur) ou `seminars` (inscriptions aux séminaires), qui suivent la même règle (OrganizationPolicy::submit).
     *
     * @return list<string>
     */
    public function blockers(User $user, Organization $organization, string $subject = 'card'): array
    {
        if ($user->can('submit', $organization)) {
            return [];
        }

        $status = $organization->verification_status;
        $isMember = $user->organizationRole($organization) === OrganizationRole::Agent;

        return array_map(fn (string $key) => __("portail.{$subject}.blocked.".$key), array_keys(array_filter([
            $status->value => $status !== VerificationStatus::Verified,
            'role' => $isMember && $status !== VerificationStatus::Suspended,
        ])));
    }

    /** PDF fourni (carte en cours de validité, droit de lecture) et déjà préparé par la file d'attente. */
    public function pdfReady(User $user, ShipperCard $card): bool
    {
        return CardAbilities::for($user, $card)['can_download_pdf'] && PrivateFile::exists($card->pdf_path);
    }

    public function pdfUrl(): string
    {
        return URL::temporarySignedRoute('app.card.pdf', now()->addMinutes(PrivateFile::LINK_MINUTES));
    }

    public function receiptUrl(?Payment $payment): ?string
    {
        return $payment && in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true) && PrivateFile::exists($payment->receipt_path)
            ? URL::temporarySignedRoute('app.card.receipt', now()->addMinutes(PrivateFile::LINK_MINUTES), ['payment' => $payment])
            : null;
    }
}
