<?php

namespace App\Actions\Freight;

use App\Enums\TruckType;
use App\Models\FreightCapacity;
use App\Models\Organization;
use App\Models\User;
use App\Support\Freight\FreightOfferFields;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Camions disponibles d'un transporteur, publiés directement (`open`). */
class PublishFreightCapacity
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'origin' => ['required', 'string', 'max:255'],
            'destination' => ['sometimes', 'nullable', 'string', 'max:255'],
            'truck_type' => ['required', Rule::enum(TruckType::class)],
            'capacity_t' => ['required', 'numeric', 'gt:0', 'max:'.FreightOfferFields::MAX_TONNES, 'decimal:0,2'],
            'trucks_count' => ['sometimes', 'integer', 'min:1', 'max:999'],
            'available_from' => ['required', ...FreightOfferFields::dateRules(), 'after_or_equal:'.FreightCapacity::today()],
            'available_to' => ['sometimes', 'nullable', ...FreightOfferFields::dateRules(), 'after_or_equal:available_from'],
        ];
    }

    /**
     * Espaces superflus, champ vide = null, capacité « 30,5 ».
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $data = Arr::only($input, array_keys(self::rules()));

        foreach ($data as $field => $value) {
            if (is_string($value)) {
                $value = Str::trim($value);
                $data[$field] = match (true) {
                    $value === '' => null,
                    $field === 'capacity_t' => preg_replace('/^(\d+),(\d{1,2})$/', '$1.$2', preg_replace('/\s+/u', '', $value)),
                    default => $value,
                };
            }
        }

        return $data;
    }

    /** @param  array<string, mixed>  $data */
    public function handle(Organization $carrier, User $user, array $data): FreightCapacity
    {
        Gate::forUser($user)->authorize('offerTransport', $carrier);
        $data = Validator::make(self::normalize($data), self::rules())->validate();

        return DB::transaction(function () use ($carrier, $user, $data) {
            $capacity = new FreightCapacity(['trucks_count' => 1, ...$data]);
            $capacity->organization()->associate($carrier);
            $capacity->creator()->associate($user);
            $capacity->save();
            $capacity->logActivity('freight_capacity.created', by: $user);

            return $capacity;
        });
    }
}
