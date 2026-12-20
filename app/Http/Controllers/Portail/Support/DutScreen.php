<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\DutStatus;
use App\Enums\OrganizationRole;
use App\Enums\VerificationStatus;
use App\Models\BscRequest;
use App\Models\DutDocument;
use App\Models\Organization;
use App\Models\User;
use App\Support\DisplayDate;
use App\Support\Dut\DutAbilities;
use App\Support\Dut\DutFields;
use App\Support\Files\PrivateFile;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\URL;

/** Textes et liens des écrans du DUT. Lecture seule : droits et contrôles viennent du domaine (App\Support\Dut). */
class DutScreen
{
    /** Rubriques de la fiche et du récapitulatif. */
    public const SECTIONS = [
        'transport' => ['carrier_name', 'tractor_plate', 'trailer_plate', 'driver_name', 'driver_phone', 'driver_license'],
        'route' => ['origin', 'destination', 'departure_at'],
        'goods' => ['goods_description', 'weight_kg', 'bsc_uuid'],
    ];

    /** « Abidjan → Bouaké », ou null si aucun lieu n'est saisi. */
    public static function route(DutDocument $dut): ?string
    {
        return filled($dut->origin) || filled($dut->destination) ? ($dut->origin ?: '…').' → '.($dut->destination ?: '…') : null;
    }

    /** Départ prévu ; l'heure n'apparaît que si elle a été saisie (minuit : date seule, comme sur le PDF). */
    public static function departure(?CarbonInterface $date): ?string
    {
        return $date && DisplayDate::format($date, 'HH:mm') !== '00:00' ? BscScreen::moment($date) : DisplayDate::format($date);
    }

    /** @return list<array{label: string, value: ?string, required: bool}> */
    public function details(DutDocument $dut, string $section): array
    {
        return array_map(fn (string $field) => [
            'label' => $this->label($field),
            'value' => $this->value($dut, $field),
            'required' => in_array($field, DutFields::REQUIRED, true),
        ], self::SECTIONS[$section]);
    }

    /** @return list<string> libellés des champs exigés et encore vides */
    public function missing(DutDocument $dut): array
    {
        return array_map($this->label(...), DutFields::missing($dut));
    }

    /** Le BSC associé a été refusé ou annulé depuis : l'émission serait refusée. */
    public function hasUnusableBsc(DutDocument $dut): bool
    {
        return $dut->bsc_request_id !== null && DutFields::linkableBsc($dut->organization)->whereKey($dut->bsc_request_id)->doesntExist();
    }

    /**
     * Choix du BSC associé. Un BSC devenu inutilisable reste affiché : il ne disparaît jamais du DUT sans être signalé.
     *
     * @return array<string, string>
     */
    public function bscOptions(Organization $organization, DutDocument $dut): array
    {
        $options = DutFields::linkableBsc($organization)->latest()->latest('id')
            ->get(['id', 'uuid', 'reference', 'port_of_loading', 'port_of_discharge'])
            ->mapWithKeys(fn (BscRequest $bsc) => [$bsc->uuid => implode(' · ', array_filter([$bsc->reference, BscScreen::route($bsc)]))])->all();

        if ($dut->bscRequest && ! isset($options[$dut->bscRequest->uuid])) {
            $options = [$dut->bscRequest->uuid => __('portail.dut.bsc_unusable', ['reference' => $dut->bscRequest->reference])] + $options;
        }

        return ['' => __('portail.dut.no_bsc')] + $options;
    }

    /**
     * Lien de la liste : l'action la plus utile à cet utilisateur.
     *
     * @return array{string, string} libellé, adresse
     */
    public function action(User $user, DutDocument $dut): array
    {
        return match (true) {
            DutAbilities::for($user, $dut)['can_edit'] => [__('portail.bsc.actions.resume'), route(DutFields::missing($dut) ? 'app.dut.edit' : 'app.dut.review', $dut)],
            $this->pdfReady($user, $dut) => [__('portail.bsc.actions.download'), $this->pdfUrl($dut)],
            default => [__('portail.actions.view'), route('app.dut.show', $dut)],
        };
    }

    public function pdfReady(User $user, DutDocument $dut): bool
    {
        return DutAbilities::for($user, $dut)['can_download_pdf'] && PrivateFile::exists($dut->pdf_path);
    }

    /** Adresse signée, de courte durée. La route vérifie aussi la session et la policy. */
    public function pdfUrl(DutDocument $dut): string
    {
        return URL::temporarySignedRoute('app.dut.pdf', now()->addMinutes(PrivateFile::LINK_MINUTES), ['dut' => $dut]);
    }

    /**
     * Pourquoi cet utilisateur ne peut pas faire avancer ce DUT ; vide s'il le peut, ou s'il n'y a plus rien à faire.
     *
     * @return list<string>
     */
    public function blockers(User $user, DutDocument $dut): array
    {
        $isDraft = $dut->status === DutStatus::Draft;

        if ($dut->status->transitions() === [] || $user->can($isDraft ? 'issue' : 'track', $dut)) {
            return [];
        }

        $status = $dut->organization->verification_status;
        $isMember = $user->organizationRole($dut->organization) === OrganizationRole::Agent;
        $reasons = match (true) {
            $status === VerificationStatus::Suspended => ['suspended'],
            $isDraft => array_filter([$status === VerificationStatus::Verified ? null : $status->value, $isMember ? 'role' : null]),
            default => ['track'],
        };

        return array_values(array_map(fn (string $key) => __('portail.dut.blocked.'.$key), $reasons));
    }

    private function label(string $field): string
    {
        return __('portail.dut.fields.'.$field);
    }

    private function value(DutDocument $dut, string $field): ?string
    {
        $value = match ($field) {
            'departure_at' => self::departure($dut->departure_at),
            'weight_kg' => $dut->weight_kg === null ? null : Figure::format($dut->weight_kg),
            'bsc_uuid' => $dut->bscRequest?->reference,
            default => $dut->getAttribute($field),
        };

        return filled($value) ? $value : null;
    }
}
