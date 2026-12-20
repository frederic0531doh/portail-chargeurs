<?php

namespace App\Http\Requests\Portail\Dut;

use App\Support\Dut\DutFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Brouillon d'un DUT. Seule la copie validée est mise en forme (`DutFields::normalize`) : après une erreur, la page
 * réaffiche la saisie d'origine. La date et l'heure de départ, deux champs à l'écran, n'en font qu'un pour le domaine.
 */
class SaveDutRequest extends FormRequest
{
    /** Bouton utilisé : `suite`. */
    public const REVIEW = 'verifier';

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        $data = $this->only(DutFields::ALL);
        $date = $data['departure_at'] ?? '';
        $time = $this->input('departure_time');

        if (array_key_exists('departure_at', $data) && is_string($date) && is_string($time)) {
            $data['departure_at'] = trim($date).'T'.trim($time);
        }

        return DutFields::normalize($data);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return DutFields::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tractor_plate.regex' => __('portail.dut.errors.plate'),
            'trailer_plate.regex' => __('portail.dut.errors.plate'),
            'trailer_plate.different' => __('portail.dut.errors.same_plate'),
            'driver_phone.regex' => __('portail.dut.errors.phone'),
            ...array_fill_keys(['weight_kg.numeric', 'weight_kg.gt', 'weight_kg.decimal'], __('portail.dut.errors.weight')),
        ];
    }
}
