<?php

namespace App\Http\Requests\Portail\Freight;

use App\Support\Freight\FreightOfferFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Offre de fret : brouillon, ou brouillon puis publication (`suite=publier`). Seule la copie validée est mise en forme
 * (`FreightOfferFields::normalize`) : après une erreur, la page réaffiche la saisie d'origine. Pour une publication, les
 * champs exigés et les dates sont contrôlés ici d'abord ; PublishFreightOffer refait le contrôle complet.
 */
class SaveFreightOfferRequest extends FormRequest
{
    /** Valeur du bouton `suite` qui publie l'offre après l'enregistrement. */
    public const PUBLISH = 'publier';

    public function publishing(): bool
    {
        return $this->input('suite') === self::PUBLISH;
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return FreightOfferFields::normalize($this->all());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->publishing() ? FreightOfferFields::publishRules() : FreightOfferFields::rules();
    }

    public function after(): array
    {
        return $this->publishing()
            ? [fn (Validator $validator) => FreightOfferFields::checkDates($validator, $validator->getData())]
            : [];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...array_fill_keys(['weight_t.numeric', 'weight_t.gt', 'weight_t.decimal'], __('portail.freight.errors.weight')),
            ...array_fill_keys(['budget_xof.integer', 'budget_xof.min'], __('portail.freight.errors.price')),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return collect(FreightOfferFields::ALL)->mapWithKeys(fn (string $field) => [$field => mb_strtolower(__('portail.freight.fields.'.$field))])->all();
    }
}
