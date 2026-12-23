<?php

namespace App\Support\Admin;

use App\Enums\ShipperCardStatus;
use App\Enums\VerificationStatus;
use App\Models\Organization;
use App\Models\ShipperCard;
use App\Support\ShipperCard\CardValidity;
use Illuminate\Database\Eloquent\Builder;

/** Bouton « Créer une carte au guichet » (IssueShipperCardAtCounter) : file des cartes, fiche d'une structure ou d'une carte refusée. */
final class CardCounter
{
    /** Structures proposées au choix ; au-delà, passer par la fiche de la structure. */
    public const CHOICES = 500;

    /** La structure peut recevoir une carte au guichet : vérifiée, sans carte ou dont la demande a été refusée. */
    public static function eligible(Organization $organization): bool
    {
        $card = $organization->shipperCards()->first();

        return $organization->isVerified() && ($card === null || $card->isRefused());
    }

    /**
     * « Créer une carte au guichet » : pour la structure donnée (champ caché), sinon avec le choix d'une structure vérifiée
     * sans carte ou dont la demande a été refusée.
     */
    public static function action(?Organization $organization): RecordAction
    {
        $card = $organization?->shipperCards()->first() ?? new ShipperCard;
        $choices = $organization ? [] : Organization::query()
            ->where('verification_status', VerificationStatus::Verified)
            ->where(fn (Builder $query) => $query->whereDoesntHave('shipperCards')
                ->orWhereHas('shipperCards', fn (Builder $query) => $query->where('status', ShipperCardStatus::Refused)))
            ->orderBy('legal_name')->limit(self::CHOICES)->get(['uuid', 'legal_name', 'ncc'])
            ->mapWithKeys(fn (Organization $choice) => [$choice->uuid => $choice->legal_name.($choice->ncc ? ' — NCC '.$choice->ncc : '')])->all();

        return RecordAction::permitted('counter', 'Créer une carte au guichet', route('admin.cards.counter'), $card, 'issueAtCounter', 'primary',
            confirm: 'Carte émise sans demande en ligne, pour une structure venue au guichet : rien n’est payé en ligne (règlement au guichet [à fournir] par l’OIC). Le QR code est créé, le PDF préparé et la structure prévenue.',
            form: 'admin.cards.partials.counter-fields',
            formData: ['proposed' => CardValidity::proposed($card), 'earliest' => CardValidity::earliest($card), 'months' => CardValidity::months(),
                'withNumber' => true, 'choices' => $choices, 'organization' => $organization, 'limit' => self::CHOICES],
            fields: $organization ? ['organization' => $organization->uuid] : [],
            arguments: [ShipperCard::class, $organization ?? new Organization]);
    }
}
