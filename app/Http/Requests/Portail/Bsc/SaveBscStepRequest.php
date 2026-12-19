<?php

namespace App\Http\Requests\Portail\Bsc;

use App\Support\Bsc\BscFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Étape 1 ou 2 du formulaire. Seule la copie validée est mise en forme (`BscFields::normalize`) : après une erreur, la
 * page réaffiche la saisie d'origine.
 */
class SaveBscStepRequest extends FormRequest
{
    /** Bouton utilisé : `suite`. */
    public const NEXT = 'continuer';

    public const PREVIOUS = 'precedente';

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return BscFields::normalize($this->only(BscFields::STEPS[$this->step()]));
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return BscFields::rules($this->step());
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'port_of_loading.regex' => __('portail.bsc.errors.port'),
            'port_of_discharge.regex' => __('portail.bsc.errors.port'),
            'port_of_discharge.different' => __('portail.bsc.errors.same_port'),
            'hs_code.regex' => __('portail.bsc.errors.hs_code'),
            'container_numbers.*.regex' => __('portail.bsc.errors.container'),
            'container_numbers.*.distinct' => __('portail.bsc.errors.container_twice'),
        ];
    }

    /** Une nouvelle demande commence à l'étape 1. */
    public function step(): int
    {
        return (int) ($this->route('step') ?? 1);
    }

    public function targetStep(): int
    {
        return match ($this->input('suite')) {
            self::NEXT => $this->step() + 1,
            self::PREVIOUS => max(1, $this->step() - 1),
            default => $this->step(),
        };
    }
}
