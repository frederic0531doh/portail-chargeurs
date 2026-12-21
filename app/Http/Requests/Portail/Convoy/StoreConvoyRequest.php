<?php

namespace App\Http\Requests\Portail\Convoy;

use App\Actions\Convoy\CreateConvoy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Nouveau convoi. L'écran envoie les véhicules cochés (`vehicules[]`) et le DUT choisi pour chacun (`dut[uuid]`) ; la
 * date et l'heure d'arrivée prévue, deux champs, n'en font qu'une. Le domaine reçoit la forme de CreateConvoy::rules().
 * Une erreur sur `vehicles.N` concerne le N-ième véhicule coché.
 */
class StoreConvoyRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        $selected = array_values(array_filter((array) $this->input('vehicules', []), is_string(...)));
        $duts = (array) $this->input('dut', []);
        $date = $this->string('eta')->trim()->value();
        $time = $this->string('eta_time')->trim()->value();

        return [
            'origin' => $this->input('origin'),
            'destination' => $this->input('destination'),
            'eta' => $date === '' ? null : ($time === '' ? $date : $date.'T'.$time),
            'eta_time' => $time === '' ? null : $time,
            'destination_checkpoint_uuid' => $this->filled('destination_checkpoint_uuid') ? $this->input('destination_checkpoint_uuid') : null,
            'vehicles' => array_map(fn (string $uuid) => [
                'vehicle_uuid' => $uuid,
                'dut_uuid' => isset($duts[$uuid]) && is_string($duts[$uuid]) && $duts[$uuid] !== '' ? $duts[$uuid] : null,
            ], $selected),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...CreateConvoy::rules(), 'eta_time' => ['nullable', 'date_format:H:i']];
    }

    /** Une heure sans date ne dit pas quel jour : elle est refusée plutôt qu'ignorée. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->filled('eta_time') && ! $this->filled('eta')) {
                    $validator->errors()->add('eta', __('portail.convoys.errors.eta_date'));
                }
            },
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $max = (int) config('portail.convoys.max_vehicles');

        return [
            'vehicles.required' => __('portail.convoys.errors.vehicles'),
            'vehicles.min' => __('portail.convoys.errors.vehicles'),
            'vehicles.max' => __('portail.convoys.errors.max', ['max' => $max]),
            'vehicles.*.vehicle_uuid.*' => __('domain.convoy_vehicle_invalid'),
            'vehicles.*.dut_uuid.*' => __('domain.convoy_dut_invalid'),
            'destination_checkpoint_uuid.*' => __('domain.convoy_checkpoint_invalid'),
            'eta_time.*' => __('portail.convoys.errors.eta_time'),
        ];
    }
}
