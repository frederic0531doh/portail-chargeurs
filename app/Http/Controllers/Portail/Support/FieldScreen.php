<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\OrganizationRole;
use App\Enums\VerificationStatus;
use App\Enums\WarehouseDuration;
use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\Parking;
use App\Models\User;
use App\Support\DisplayDate;
use App\Support\Dut\DutFields;
use App\Support\Field\FieldRequestFields;
use App\Support\Money;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * Services de terrain de l'espace chargeur (App-ServicesTerrain.dc.html) : champs du formulaire de chaque type, dans
 * l'ordre de la maquette, encadrés de droite, objet et date des demandes. Aucune règle : la saisie est contrôlée par
 * App\Support\Field\FieldRequestFields et les actions App\Actions\Field.
 *
 * @phpstan-type Input array{name: string, key: string, type: string, label: string, options: array<string, string>, placeholder: ?string, full: bool, required: bool, attributes: array<string, string>}
 */
class FieldScreen
{
    /** Champs du formulaire, dans l'ordre de la maquette. `requested_for` et `requested_time` : date et heure souhaitées. */
    public const FORM = [
        'parking' => ['parking_uuid', 'requested_for', 'requested_time', 'trucks_count', 'plates', 'dut_uuid'],
        'bonded_warehouse' => ['goods', 'bsc_uuid', 'weight_t', 'volume_m3', 'requested_for', 'duration'],
        'transit' => ['declaration_number', 'bsc_uuid', 'from_location', 'to_warehouse', 'requested_for', 'containers_count'],
        'escort' => ['escort_link', 'from', 'to', 'requested_for', 'requested_time', 'vehicles_count', 'goods'],
    ];

    /** Champs pleine largeur (maquette). */
    private const FULL = ['parking_uuid', 'dut_uuid', 'escort_link', 'parking.dut_uuid', 'bonded_warehouse.goods'];

    /** Sigle de la colonne « Service » de l'historique (maquette). */
    public const SIGNS = ['parking' => 'PARC', 'bonded_warehouse' => 'ERD', 'transit' => 'TRANSIT', 'escort' => 'ESC'];

    /** Fiche du service (`services.show`). */
    public const SHEETS = ['parking' => 'parcs', 'bonded_warehouse' => 'entrepot-sous-douane', 'transit' => 'transit', 'escort' => 'escorte'];

    /** Choix « Convoi ou DUT » de l'escorte : préfixe de la valeur => clé de `details`. */
    public const ESCORT_LINKS = ['convoy' => 'convoy_uuid', 'dut' => 'dut_uuid'];

    /** Segment de l'adresse (`parcs`, `entrepot`, `transit`, `escorte`) => type. */
    public static function type(string $segment): FieldRequestType
    {
        foreach (FieldRequestType::cases() as $type) {
            if ($type->segment() === $segment) {
                return $type;
            }
        }

        abort(404);
    }

    /** Libellé d'un champ du formulaire, propre au type (la date est une arrivée, une entrée ou un départ). */
    public static function label(FieldRequestType $type, string $key): string
    {
        return __('portail.field.labels.'.$type->value)[$key] ?? $key;
    }

    /**
     * Champs du formulaire d'un type, avec leurs choix.
     *
     * @return list<Input>
     */
    public function form(FieldRequestType $type, Organization $organization, FieldRequest $request): array
    {
        $required = ['requested_for', ...FieldRequestFields::for($type)->required()];

        return array_map(fn (string $key) => [
            'key' => $key,
            'name' => in_array($key, ['requested_for', 'requested_time', 'escort_link'], true) ? $key : "details[{$key}]",
            'type' => $this->inputType($key),
            'label' => self::label($type, $key),
            'options' => $this->options($key, $organization, $request),
            'placeholder' => Lang::has($placeholder = "portail.field.placeholders.{$type->value}.{$key}") ? __($placeholder) : null,
            'full' => in_array($key, self::FULL, true) || in_array($type->value.'.'.$key, self::FULL, true),
            'required' => in_array($key, $required, true),
            'attributes' => $this->attributes($key),
        ], self::FORM[$type->value]);
    }

    /**
     * Valeurs enregistrées, au format des champs du formulaire (vide pour une nouvelle demande).
     *
     * @return array<string, ?string>
     */
    public function values(FieldRequest $request): array
    {
        if (! $request->exists) {
            return [];
        }

        $details = FieldRequestFields::values($request)['details'];
        $date = $request->requested_for?->copy()->setTimezone(config('portail.timezone'));
        $time = $date?->format('H:i');
        $values = ['requested_for' => $date?->format('Y-m-d'), 'requested_time' => $time === '00:00' ? null : $time];

        foreach ($details as $key => $value) {
            $values[$key] = match (true) {
                $key === 'plates' => implode(', ', (array) $value),
                in_array($key, ['weight_t', 'volume_m3'], true) => Figure::input($value),
                default => (string) $value,
            };
        }

        if ($request->type === FieldRequestType::Escort) {
            $values['escort_link'] = match (true) {
                isset($details['convoy_uuid']) => 'convoy:'.$details['convoy_uuid'],
                isset($details['dut_uuid']) => 'dut:'.$details['dut_uuid'],
                default => '',
            };
        }

        return $values;
    }

    /**
     * Encadrés de droite : places des parcs, prochaine escorte, informations encore à fournir par l'OIC.
     *
     * @return list<array{title: string, text: string, status: ?array{label: string, color: string}, percent: ?int}>
     */
    public function side(FieldRequestType $type, Organization $organization): array
    {
        return match ($type) {
            FieldRequestType::Parking => FieldRequestFields::activeParkings()->orderBy('name')->get()
                ->map(fn (Parking $parking) => [
                    'title' => __('portail.field.side.parking', ['name' => $parking->name]),
                    'text' => $parking->availableSpaces() === null
                        ? __('portail.field.side.spaces_unknown')
                        : __('portail.field.side.spaces', ['free' => $parking->availableSpaces(), 'capacity' => $parking->capacity]),
                    'status' => $parking->isFull()
                        ? ['label' => __('portail.field.side.full'), 'color' => 'wait']
                        : ['label' => __('portail.field.side.open'), 'color' => 'ok'],
                    'percent' => $parking->capacity ? (int) min(100, round($parking->occupied * 100 / $parking->capacity)) : null,
                ])->all(),
            FieldRequestType::Escort => [$this->nextEscort($organization)],
            default => [[
                'title' => __('portail.field.side.'.$type->value.'.title'),
                'text' => __('portail.field.side.'.$type->value.'.text'),
                'status' => ['label' => __('portail.field.side.information'), 'color' => 'info'],
                'percent' => null,
            ]],
        };
    }

    /** Objet de la demande, dans la langue courante (colonne « Objet » de la maquette). */
    public static function subject(FieldRequest $request): string
    {
        $details = $request->details ?? [];
        $count = fn (string $key, string $text) => ($details[$key] ?? 0) > 0 ? trans_choice('portail.field.subject.'.$text, (int) $details[$key]) : null;
        $route = filled($details['from'] ?? null) || filled($details['to'] ?? null)
            ? ($details['from'] ?? '…').' → '.($details['to'] ?? '…')
            : null;

        $parts = match ($request->type) {
            FieldRequestType::Parking => [$count('trucks_count', 'trucks'), $request->chosenParking()?->name],
            FieldRequestType::BondedWarehouse => [
                $details['goods'] ?? null,
                isset($details['weight_t']) ? Figure::format($details['weight_t'])."\u{00A0}t" : null,
                isset($details['duration']) ? WarehouseDuration::tryFrom($details['duration'])?->label() : null,
            ],
            FieldRequestType::Transit => [
                $details['declaration_number'] ?? null,
                filled($details['to_warehouse'] ?? null) ? __('portail.field.subject.transfer', ['to' => $details['to_warehouse']]) : null,
                $count('containers_count', 'containers'),
            ],
            FieldRequestType::Escort => [
                $request->convoy ? __('portail.field.subject.convoy', ['reference' => $request->convoy->reference]) : null,
                $count('vehicles_count', 'vehicles'),
                $route,
            ],
        };

        return implode(' · ', array_map(fn (string $part) => Str::limit($part, 80), array_filter($parts, filled(...))))
            ?: __('portail.dashboard.subject.none');
    }

    /** « 19 déc. 2026, 06 h 00 », ou la date seule quand aucune heure n'est donnée. */
    public static function wanted(FieldRequest $request): ?string
    {
        $date = $request->requested_for?->copy()->setTimezone(config('portail.timezone'));

        if ($date === null) {
            return null;
        }

        return $date->format('H:i') === '00:00'
            ? DisplayDate::format($date)
            : __('portail.field.wanted', ['date' => DisplayDate::format($date), 'time' => BscScreen::time($date)]);
    }

    /**
     * Informations de la demande, pour sa fiche : libellé, valeur affichée, champ exigé à l'envoi.
     *
     * @return list<array{label: string, value: ?string, required: bool}>
     */
    public function details(FieldRequest $request): array
    {
        $type = $request->type;
        $details = $request->details ?? [];
        $required = ['requested_for', ...FieldRequestFields::for($type)->required()];
        $rows = [];

        foreach (self::FORM[$type->value] as $key) {
            if ($key === 'requested_time') {
                continue;
            }

            $value = match ($key) {
                'requested_for' => self::wanted($request),
                'parking_uuid' => $request->chosenParking()?->name,
                'bsc_uuid' => $request->bscRequest?->reference,
                'dut_uuid' => $request->dutDocument?->reference,
                'escort_link' => implode(' · ', array_filter([$request->convoy?->reference, $request->dutDocument?->reference])) ?: null,
                'plates' => isset($details['plates']) && $details['plates'] !== [] ? implode(', ', $details['plates']) : null,
                'weight_t' => isset($details['weight_t']) ? Figure::format($details['weight_t'])."\u{00A0}t" : null,
                'volume_m3' => isset($details['volume_m3']) ? Figure::format($details['volume_m3'])."\u{00A0}m³" : null,
                'duration' => isset($details['duration']) ? WarehouseDuration::tryFrom($details['duration'])?->label() : null,
                default => isset($details[$key]) ? (string) $details[$key] : null,
            };

            $rows[] = ['label' => self::label($type, $key), 'value' => $value, 'required' => in_array($key, $required, true)];
        }

        return $rows;
    }

    /** @return list<string> libellés des champs exigés encore vides */
    public function missing(FieldRequest $request): array
    {
        return array_map(
            fn (string $field) => self::label($request->type, Str::after($field, 'details.')),
            FieldRequestFields::missing($request),
        );
    }

    /** Frais : montant fixé par l'OIC à la confirmation, jamais un montant supposé. */
    public function fee(FieldRequest $request): string
    {
        return match (true) {
            $request->amount_xof > 0 => Money::xof((int) $request->amount_xof),
            in_array($request->status, [FieldRequestStatus::Draft, FieldRequestStatus::Submitted, FieldRequestStatus::InReview], true) => __('portail.field.fees.undecided'),
            default => __('portail.field.fees.none'),
        };
    }

    /**
     * Pourquoi cet utilisateur ne peut ni envoyer ni payer ; vide s'il le peut.
     *
     * @return list<string>
     */
    public function blockers(User $user, Organization $organization): array
    {
        if ($user->can('submit', $organization)) {
            return [];
        }

        $status = $organization->verification_status;
        $isMember = $user->organizationRole($organization) === OrganizationRole::Agent;

        return array_map(fn (string $key) => __('portail.bsc.blocked.'.$key), array_keys(array_filter([
            $status->value => $status !== VerificationStatus::Verified,
            'role' => $isMember && $status !== VerificationStatus::Suspended,
        ])));
    }

    /** @return array{title: string, text: string, status: ?array{label: string, color: string}, percent: null} */
    private function nextEscort(Organization $organization): array
    {
        $next = $organization->fieldRequests()->where('type', FieldRequestType::Escort)->whereIn('status', FieldRequest::OPEN)
            ->where('requested_for', '>=', now()->tz(config('portail.timezone'))->startOfDay()->utc())
            ->with(['convoy' => fn ($query) => $query->where('convoys.organization_id', $organization->id)])
            ->orderBy('requested_for')->orderBy('id')->first();

        return [
            'title' => __('portail.field.side.escort.title'),
            'text' => $next === null ? __('portail.field.side.escort.none') : implode(' · ', array_filter([
                $next->convoy?->reference ?? $next->reference,
                __('portail.field.side.escort.departure', ['date' => self::wanted($next)]),
                $next->details['from'] ?? null,
            ], filled(...))),
            'status' => $next === null ? null : ['label' => $next->status->label(), 'color' => $next->status->color()],
            'percent' => null,
        ];
    }

    private function inputType(string $key): string
    {
        return match ($key) {
            'parking_uuid', 'bsc_uuid', 'dut_uuid', 'duration', 'to_warehouse', 'escort_link' => 'select',
            'requested_for' => 'date',
            'requested_time' => 'time',
            'trucks_count', 'containers_count', 'vehicles_count' => 'number',
            default => 'text',
        };
    }

    /** @return array<string, string> */
    private function attributes(string $key): array
    {
        return match ($key) {
            'trucks_count', 'containers_count', 'vehicles_count' => ['min' => '1', 'max' => (string) FieldRequestFields::MAX_COUNT, 'inputmode' => 'numeric'],
            'weight_t', 'volume_m3' => ['inputmode' => 'decimal', 'autocomplete' => 'off'],
            'plates' => ['autocomplete' => 'off', 'autocapitalize' => 'characters'],
            'goods', 'from', 'to', 'from_location' => ['maxlength' => '255'],
            'declaration_number' => ['maxlength' => '50', 'autocomplete' => 'off'],
            default => [],
        };
    }

    /** @return array<string, string> */
    private function options(string $key, Organization $organization, FieldRequest $request): array
    {
        return match ($key) {
            'parking_uuid' => $this->parkingOptions($request),
            'bsc_uuid' => $this->bscOptions($organization, $request),
            'dut_uuid' => $this->dutOptions($organization, $request),
            'escort_link' => $this->escortOptions($organization, $request),
            'duration' => ['' => __('portail.field.choose'), ...WarehouseDuration::options()],
            'to_warehouse' => $this->warehouseOptions($request),
            default => [],
        };
    }

    /** @return array<string, string> */
    private function parkingOptions(FieldRequest $request): array
    {
        $options = FieldRequestFields::activeParkings()->orderBy('name')->pluck('name', 'uuid')->all();
        $chosen = $request->exists ? $request->chosenParking() : null;

        if ($chosen && ! isset($options[$chosen->uuid])) {
            $options = [$chosen->uuid => __('portail.field.parking_closed', ['name' => $chosen->name])] + $options;
        }

        return ['' => __('portail.field.choose_parking')] + $options;
    }

    /** @return array<string, string> */
    private function bscOptions(Organization $organization, FieldRequest $request): array
    {
        $options = DutFields::linkableBsc($organization)->latest()->latest('id')
            ->get(['id', 'uuid', 'reference', 'port_of_loading', 'port_of_discharge'])
            ->mapWithKeys(fn (BscRequest $bsc) => [$bsc->uuid => implode(' · ', array_filter([$bsc->reference, BscScreen::route($bsc)]))])->all();
        $current = $request->exists ? $request->bscRequest : null;

        if ($current && ! isset($options[$current->uuid])) {
            $options = [$current->uuid => __('portail.dut.bsc_unusable', ['reference' => $current->reference])] + $options;
        }

        return ['' => __('portail.dut.no_bsc')] + $options;
    }

    /** @return array<string, string> */
    private function dutOptions(Organization $organization, FieldRequest $request): array
    {
        $options = FieldRequestFields::linkableDut($organization)->latest()->latest('id')
            ->get(['id', 'uuid', 'reference', 'origin', 'destination'])
            ->mapWithKeys(fn (DutDocument $dut) => [$dut->uuid => implode(' · ', array_filter([$dut->reference, DutScreen::route($dut)]))])->all();
        $current = $request->exists ? $request->dutDocument : null;

        if ($current && ! isset($options[$current->uuid])) {
            $options = [$current->uuid => __('portail.field.link_unusable', ['reference' => $current->reference])] + $options;
        }

        return ['' => __('portail.dut.no_bsc')] + $options;
    }

    /**
     * « Convoi ou DUT » : convois pas encore partis (avec leurs DUT), puis DUT sans convoi proposé. « Nouveau convoi » :
     * aucun lien.
     *
     * @return array<string, string>
     */
    private function escortOptions(Organization $organization, FieldRequest $request): array
    {
        $convoys = FieldRequestFields::linkableConvoy($organization, $request->exists ? $request : null)
            ->with(['duts' => fn ($query) => $query->select(['id', 'convoy_id', 'reference'])->orderBy('id')])
            ->latest()->latest('id')->get(['id', 'uuid', 'reference']);
        $options = $convoys->mapWithKeys(fn (Convoy $convoy) => [
            'convoy:'.$convoy->uuid => implode(' · ', [$convoy->reference, ...$convoy->duts->pluck('reference')->all()]),
        ])->all();

        $duts = FieldRequestFields::linkableDut($organization)
            ->where(fn ($query) => $query->whereNull('convoy_id')->orWhereNotIn('convoy_id', $convoys->modelKeys()))
            ->latest()->latest('id')->get(['id', 'uuid', 'reference']);

        foreach ($duts as $dut) {
            $options['dut:'.$dut->uuid] = $dut->reference;
        }

        $current = $request->exists ? match (true) {
            $request->convoy !== null => ['convoy:'.$request->convoy->uuid, $request->convoy->reference],
            $request->dutDocument !== null => ['dut:'.$request->dutDocument->uuid, $request->dutDocument->reference],
            default => null,
        } : null;

        if ($current && ! isset($options[$current[0]])) {
            $options = [$current[0] => __('portail.field.link_unusable', ['reference' => $current[1]])] + $options;
        }

        return ['' => __('portail.field.new_convoy')] + $options;
    }

    /**
     * Entrepôt de destination du transit : liste de la maquette, enregistrée en texte libre (`to_warehouse`). Une autre
     * valeur déjà enregistrée (application mobile) reste proposée.
     *
     * @return array<string, string>
     */
    private function warehouseOptions(FieldRequest $request): array
    {
        $labels = __('portail.field.warehouses');
        $options = array_combine($labels, $labels);
        $current = $request->exists ? ($request->details['to_warehouse'] ?? null) : null;

        if (is_string($current) && ! isset($options[$current])) {
            $options = [$current => $current] + $options;
        }

        return ['' => __('portail.field.choose')] + $options;
    }
}
