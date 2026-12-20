<?php

namespace App\Actions\Convoy;

use App\Enums\DutStatus;
use App\Models\Checkpoint;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Convoy\ConvoyFields;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Nouveau convoi `planned`, avec ses véhicules et, pour chacun, son DUT facultatif. Un véhicule ou un DUT ne figure
 * que dans un seul convoi non terminé ; le DUT doit porter l'immatriculation du véhicule.
 */
class CreateConvoy
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'origin' => ['required', 'string', 'max:255'],
            'destination' => ['required', 'string', 'max:255'],
            'eta' => ['sometimes', 'nullable', 'string', ConvoyFields::dateRule()],
            'destination_checkpoint_uuid' => ['sometimes', 'nullable', 'uuid'],
            'vehicles' => ['required', 'array', 'list', 'min:1', 'max:'.config('portail.convoys.max_vehicles')],
            'vehicles.*' => ['array'],
            'vehicles.*.vehicle_uuid' => ['required', 'uuid', 'distinct:ignore_case'],
            'vehicles.*.dut_uuid' => ['sometimes', 'nullable', 'uuid', 'distinct:ignore_case'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function handle(Organization $organization, User $user, array $data): Convoy
    {
        Gate::forUser($user)->authorize('submit', $organization);
        $data = Validator::make($data, self::rules())->validate();
        $lines = collect($data['vehicles'])->map(fn (array $line) => [
            'vehicle_uuid' => Str::lower($line['vehicle_uuid']),
            'dut_uuid' => isset($line['dut_uuid']) ? Str::lower($line['dut_uuid']) : null,
        ]);

        return DB::transaction(function () use ($organization, $user, $data, $lines) {
            // Verrou sur la structure : deux créations simultanées ne prennent pas le même véhicule ou le même DUT.
            Organization::query()->lockForUpdate()->findOrFail($organization->getKey());

            $vehicles = $organization->vehicles()->whereIn('uuid', $lines->pluck('vehicle_uuid'))->withCount('activeConvoys')->get()->keyBy('uuid');
            $duts = $organization->dutDocuments()->whereIn('uuid', $lines->pluck('dut_uuid')->filter())->with('convoy')->get()->keyBy('uuid');
            $checkpoint = $this->checkpoint($data['destination_checkpoint_uuid'] ?? null);
            $this->ensureLinkable($lines, $vehicles, $duts);

            $convoy = new Convoy([
                'origin' => $data['origin'],
                'destination' => $data['destination'],
                'eta' => ConvoyFields::parseDate($data['eta'] ?? null),
            ]);
            $convoy->organization()->associate($organization);
            $convoy->destinationCheckpoint()->associate($checkpoint);
            $convoy->save();

            foreach ($lines as $line) {
                $dut = $line['dut_uuid'] ? $duts[$line['dut_uuid']] : null;
                $convoy->vehicles()->attach($vehicles[$line['vehicle_uuid']], ['dut_document_id' => $dut?->getKey()]);
                $dut?->forceFill(['convoy_id' => $convoy->getKey()])->save();
            }

            $convoy->logActivity('convoy.created', ['vehicles' => $lines->count()], $user);

            return $convoy;
        });
    }

    private function checkpoint(?string $uuid): ?Checkpoint
    {
        return $uuid === null ? null : Checkpoint::query()->where('uuid', Str::lower($uuid))->first()
            ?? throw ValidationException::withMessages(['destination_checkpoint_uuid' => __('domain.convoy_checkpoint_invalid')]);
    }

    /**
     * @param  Collection<int, array{vehicle_uuid: string, dut_uuid: ?string}>  $lines
     * @param  Collection<string, Vehicle>  $vehicles
     * @param  Collection<string, DutDocument>  $duts
     */
    private function ensureLinkable(Collection $lines, Collection $vehicles, Collection $duts): void
    {
        $errors = [];

        foreach ($lines as $i => $line) {
            $vehicle = $vehicles[$line['vehicle_uuid']] ?? null;

            if ($vehicle === null || $vehicle->active_convoys_count > 0) {
                $errors["vehicles.{$i}.vehicle_uuid"] = __('domain.convoy_vehicle_invalid');

                continue;
            }

            if ($line['dut_uuid'] === null) {
                continue;
            }

            $dut = $duts[$line['dut_uuid']] ?? null;

            if ($dut === null || ! in_array($dut->status, [DutStatus::Issued, DutStatus::InTransit], true) || $dut->convoy?->isActive()) {
                $errors["vehicles.{$i}.dut_uuid"] = __('domain.convoy_dut_invalid');
            } elseif (Vehicle::comparablePlate($dut->tractor_plate) !== Vehicle::comparablePlate($vehicle->plate)) {
                $errors["vehicles.{$i}.dut_uuid"] = __('domain.convoy_dut_plate');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
