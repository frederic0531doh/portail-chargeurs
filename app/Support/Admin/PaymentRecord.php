<?php

namespace App\Support\Admin;

use App\Models\BscRequest;
use App\Models\FieldRequest;
use App\Models\Payment;
use App\Models\SeminarRegistration;
use App\Models\ShipperCard;
use App\Models\User;
use App\Support\PayableTypes;

/** Dossier payé, vu depuis le module Paiements : type, libellé, et fiche admin si l'agent a accès à son module. */
final class PaymentRecord
{
    /** @return array<string, string> clé de PayableTypes => libellé */
    public static function types(): array
    {
        return collect(array_keys(PayableTypes::MODELS))->mapWithKeys(fn (string $type) => [$type => self::typeLabel($type)])->all();
    }

    /** @param  string  $type  clé de PayableTypes ou type morphique */
    public static function typeLabel(string $type): string
    {
        return match (isset(PayableTypes::MODELS[$type]) ? $type : PayableTypes::nameOf($type)) {
            'bsc' => 'BSC',
            'field_request' => 'Demande de terrain',
            'shipper_card' => 'Carte du chargeur',
            'seminar_registration' => 'Inscription à un séminaire',
            default => $type,
        };
    }

    /** Libellé du dossier : sa référence, sinon son type. */
    public static function label(Payment $payment): string
    {
        $payable = $payment->payable;

        return match (true) {
            $payable === null => 'Dossier supprimé',
            $payable instanceof SeminarRegistration => 'Inscription · '.($payable->session?->title_fr ?? 'session supprimée'),
            $payable instanceof ShipperCard => $payable->number ? 'Carte n° '.$payable->number : 'Demande de carte',
            filled($payable->getAttribute('reference')) => (string) $payable->getAttribute('reference'),
            default => self::typeLabel($payment->payable_type),
        };
    }

    /** Fiche admin du dossier, ou null si l'agent n'a pas accès à son module (ou dossier supprimé). */
    public static function url(Payment $payment, User $agent): ?string
    {
        $payable = $payment->payable;

        return match (true) {
            $payable instanceof BscRequest => AdminModule::Bsc->allows($agent) ? route('admin.bsc.show', $payable) : null,
            $payable instanceof FieldRequest => AdminModule::Parking->allows($agent) ? route('admin.field.show', $payable) : null,
            $payable instanceof ShipperCard => AdminModule::Cards->allows($agent) ? route('admin.cards.show', $payable) : null,
            $payable instanceof SeminarRegistration => AdminModule::Seminars->allows($agent) && $payable->session
                ? route('admin.seminars.show', $payable->session) : null,
            default => null,
        };
    }

    /** Référence courte d'un paiement : celle du prestataire, sinon le début de son identifiant. */
    public static function reference(Payment $payment): string
    {
        return $payment->provider_reference ?: strtoupper(substr((string) $payment->uuid, 0, 8));
    }
}
