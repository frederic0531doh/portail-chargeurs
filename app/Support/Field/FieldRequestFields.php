<?php

namespace App\Support\Field;

use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Enums\FieldRequestType;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\Parking;
use App\Support\Dut\DutFields;
use App\Support\Field\Details\BondedWarehouseDetails;
use App\Support\Field\Details\EscortDetails;
use App\Support\Field\Details\FieldDetails;
use App\Support\Field\Details\ParkingDetails;
use App\Support\Field\Details\TransitDetails;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Saisie d'une demande de terrain : `requested_for` (date souhaitée, commune aux quatre types) et `details` (champs du
 * type, App\Support\Field\Details). Définition unique, commune au web, à l'API et aux actions. Les liens sont saisis par
 * leur `uuid` dans `details` et enregistrés dans les colonnes (`details.parking_id` pour le parc).
 */
final class FieldRequestFields
{
    /** Borne technique d'un nombre de camions, de véhicules ou de conteneurs : pas une règle de l'OIC. */
    public const MAX_COUNT = 500;

    /** Tonnage ou volume d'une colonne decimal(10,2). */
    public const MAX_MEASURE = 99_999_999;

    /** Clé de `details` => lien. */
    public const LINKS = ['parking_uuid' => 'parking', 'bsc_uuid' => 'bsc', 'dut_uuid' => 'dut', 'convoy_uuid' => 'convoy'];

    public static function for(FieldRequestType $type): FieldDetails
    {
        return match ($type) {
            FieldRequestType::Parking => new ParkingDetails,
            FieldRequestType::BondedWarehouse => new BondedWarehouseDetails,
            FieldRequestType::Transit => new TransitDetails,
            FieldRequestType::Escort => new EscortDetails,
        };
    }

    /** @return list<mixed> immatriculation, au format du DUT */
    public static function plateRules(): array
    {
        return ['string', 'max:20', 'regex:/^[A-Z0-9]+(?:[ -]+[A-Z0-9]+)*$/'];
    }

    /** @return list<mixed> tonnes ou m³ */
    public static function measureRules(): array
    {
        return ['numeric', 'gt:0', 'max:'.self::MAX_MEASURE, 'decimal:0,2'];
    }

    /** @return list<string> clés de `details` du type (sans les règles des éléments d'une liste) */
    public static function keys(FieldRequestType $type): array
    {
        return array_values(array_filter(array_keys(self::for($type)->rules()), fn (string $key) => ! str_contains($key, '.')));
    }

    /**
     * Brouillon : tout est facultatif, mais un champ rempli doit être au bon format.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(FieldRequestType $type): array
    {
        $rules = [
            'requested_for' => ['sometimes', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (! is_string($value) || ! preg_match(DutFields::DEPARTURE, $value, $date) || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                    $fail('validation.date')->translate();
                }
            }],
            'details' => ['sometimes', 'array'],
        ];

        foreach (self::for($type)->rules() as $key => $rule) {
            $rules["details.{$key}"] = str_contains($key, '.') ? $rule : ['sometimes', 'nullable', ...$rule];
        }

        return $rules;
    }

    /** @return array<string, array<int, mixed>> règles de l'envoi à l'OIC */
    public static function submissionRules(FieldRequestType $type): array
    {
        $rules = self::rules($type);
        $rules['requested_for'] = ['required', ...array_slice($rules['requested_for'], 2)];

        foreach (self::for($type)->required() as $key) {
            $rules["details.{$key}"] = ['required', ...array_slice($rules["details.{$key}"], 2)];
        }

        return $rules;
    }

    /**
     * Met en forme la saisie avant la validation : espaces superflus, champ vide = null, immatriculations en majuscules
     * (liste, ou texte séparé par des virgules), mesures « 12,5 ». Les clés d'un autre type sont retirées.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input, FieldRequestType $type): array
    {
        $data = Arr::only($input, ['requested_for', 'details']);

        if (isset($data['requested_for']) && is_string($data['requested_for'])) {
            $data['requested_for'] = Str::trim($data['requested_for']) ?: null;
        }

        if (! isset($data['details']) || ! is_array($data['details'])) {
            return $data;
        }

        $details = Arr::only($data['details'], self::keys($type));

        foreach ($details as $key => $value) {
            if (is_string($value)) {
                $value = Str::trim($value);
                $value = match (true) {
                    $value === '' => null,
                    $key === 'plates' => explode(',', $value),
                    in_array($key, ['weight_t', 'volume_m3'], true) => preg_replace('/^(\d+),(\d{1,2})$/', '$1.$2', preg_replace('/\s+/u', '', $value)),
                    isset(self::LINKS[$key]) => Str::lower($value),
                    default => $value,
                };
            }

            if ($key === 'plates' && is_array($value)) {
                $value = array_values(array_filter(
                    array_map(fn (mixed $plate) => is_string($plate) ? Str::upper(Str::squish($plate)) : $plate, $value),
                    fn (mixed $plate) => $plate !== '',
                ));
            }

            $details[$key] = $value;
        }

        $data['details'] = $details;

        return $data;
    }

    /**
     * Enregistre une saisie validée : seuls les champs présents changent, `null` efface. Les liens sont cherchés parmi
     * les dossiers que la structure peut associer ; sinon erreur sur le champ.
     *
     * @param  array<string, mixed>  $data
     */
    public static function apply(FieldRequest $request, Organization $organization, array $data): FieldRequest
    {
        if (array_key_exists('requested_for', $data)) {
            $request->requested_for = $data['requested_for'] === null ? null
                : CarbonImmutable::parse($data['requested_for'], config('portail.timezone'))->utc();
        }

        $details = $request->details ?? [];

        foreach ($data['details'] ?? [] as $key => $value) {
            match ($key) {
                'parking_uuid' => $value === null ? Arr::forget($details, 'parking_id')
                    : $details['parking_id'] = self::activeParkings()->where('uuid', $value)->value('id') ?? self::fail($key, 'domain.field_request_parking_invalid'),
                'bsc_uuid' => $request->bscRequest()->associate($value === null ? null
                    : DutFields::linkableBsc($organization)->where('uuid', $value)->first() ?? self::fail($key, 'domain.dut_bsc_invalid')),
                'dut_uuid' => $request->dutDocument()->associate($value === null ? null
                    : self::linkableDut($organization)->where('uuid', $value)->first() ?? self::fail($key, 'domain.field_request_dut_invalid')),
                'convoy_uuid' => $request->convoy()->associate($value === null ? null
                    : self::linkableConvoy($organization, $request)->where('uuid', $value)->first() ?? self::fail($key, 'domain.field_request_convoy_invalid')),
                default => $value === null ? Arr::forget($details, $key) : $details[$key] = self::cast($key, $value),
            };
        }

        $request->details = $details;

        return $request->unsetRelation('chosenParking');
    }

    /** @return array<string, mixed> valeurs enregistrées, au format de la saisie */
    public static function values(FieldRequest $request): array
    {
        $details = Arr::only($request->details ?? [], self::keys($request->type));
        $links = [
            'parking_uuid' => fn () => $request->chosenParking()?->uuid,
            'bsc_uuid' => fn () => $request->bscRequest?->uuid,
            'dut_uuid' => fn () => $request->dutDocument?->uuid,
            'convoy_uuid' => fn () => $request->convoy?->uuid,
        ];

        foreach (array_intersect_key($links, array_flip(self::keys($request->type))) as $key => $resolve) {
            $details[$key] = $resolve();
        }

        return ['requested_for' => $request->requested_for?->toIso8601String(), 'details' => array_filter($details, fn ($value) => $value !== null)];
    }

    /** @return list<string> champs exigés encore vides : `requested_for`, `details.<clé>` */
    public static function missing(FieldRequest $request): array
    {
        $values = self::values($request);
        $missing = $values['requested_for'] === null ? ['requested_for'] : [];

        foreach (self::for($request->type)->required() as $key) {
            if (blank($values['details'][$key] ?? null)) {
                $missing[] = "details.{$key}";
            }
        }

        return $missing;
    }

    /**
     * Contrôles de l'envoi, après celui des formats : jour souhaité pas encore passé (heure d'Abidjan), pas plus
     * d'immatriculations que de camions, liens toujours valables.
     */
    public static function checkSubmission(Validator $validator, FieldRequest $request): void
    {
        $errors = $validator->errors();

        if (! $errors->has('requested_for') && $request->requested_for !== null
            && $request->requested_for->clone()->tz(config('portail.timezone'))->endOfDay()->isPast()) {
            $errors->add('requested_for', __('domain.field_request_date_past'));
        }

        $details = $request->details ?? [];

        if (isset($details['plates'], $details['trucks_count']) && count($details['plates']) > (int) $details['trucks_count']) {
            $errors->add('details.plates', __('domain.field_request_too_many_plates'));
        }

        $organization = $request->organization;
        $invalid = [
            'details.parking_uuid' => ['domain.field_request_parking_invalid', isset($details['parking_id']) && ! self::activeParkings()->whereKey($details['parking_id'])->exists()],
            'details.bsc_uuid' => ['domain.dut_bsc_invalid', $request->bsc_request_id !== null && ! DutFields::linkableBsc($organization)->whereKey($request->bsc_request_id)->exists()],
            'details.dut_uuid' => ['domain.field_request_dut_invalid', $request->dut_document_id !== null && ! self::linkableDut($organization)->whereKey($request->dut_document_id)->exists()],
            'details.convoy_uuid' => ['domain.field_request_convoy_invalid', $request->convoy_id !== null && ! self::linkableConvoy($organization, $request)->whereKey($request->convoy_id)->exists()],
        ];

        foreach ($invalid as $field => [$message, $isInvalid]) {
            if ($isInvalid) {
                $errors->add($field, __($message));
            }
        }
    }

    /** @return Builder<Parking> parcs ouverts aux réservations (liste de choix et contrôle) */
    public static function activeParkings(): Builder
    {
        return Parking::query()->where('is_active', true);
    }

    /** @return Builder<DutDocument> DUT de la structure, émis ou en route (parc, escorte) */
    public static function linkableDut(Organization $organization): Builder
    {
        return DutDocument::query()->whereBelongsTo($organization)->whereIn('status', [DutStatus::Issued, DutStatus::InTransit]);
    }

    /** @return Builder<Convoy> convois de la structure pas encore partis, sans autre demande d'escorte ouverte */
    public static function linkableConvoy(Organization $organization, ?FieldRequest $except = null): Builder
    {
        $escorted = FieldRequest::query()->select('convoy_id')->whereNotNull('convoy_id')
            ->where('type', FieldRequestType::Escort)->whereIn('status', FieldRequest::OPEN)
            ->when($except?->exists, fn (Builder $query) => $query->whereKeyNot($except->getKey()));

        return Convoy::query()->whereBelongsTo($organization)->where('status', ConvoyStatus::Planned)->whereNotIn('id', $escorted);
    }

    /** Nombres enregistrés comme nombres, même saisis en texte. */
    private static function cast(string $key, mixed $value): mixed
    {
        return match (true) {
            str_ends_with($key, '_count') => (int) $value,
            in_array($key, ['weight_t', 'volume_m3'], true) => (float) $value,
            default => $value,
        };
    }

    private static function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages(["details.{$key}" => __($message)]);
    }
}
