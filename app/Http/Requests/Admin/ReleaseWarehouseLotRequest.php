<?php

namespace App\Http\Requests\Admin;

use App\Actions\Field\ReleaseWarehouseLot;
use App\Http\Requests\Admin\Concerns\NormalizesAdminInput;
use Illuminate\Foundation\Http\FormRequest;

/** Sortie fractionnée d'un lot : règles du domaine. Les droits sont vérifiés par l'action métier. */
class ReleaseWarehouseLotRequest extends FormRequest
{
    use NormalizesAdminInput;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ReleaseWarehouseLot::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['weight_t' => 'poids sorti', 'volume_m3' => 'volume sorti', 'reference' => 'n° de la déclaration de sortie', 'final' => 'dernière sortie'];
    }

    /** @return array{weight_t?: string, volume_m3?: string, reference?: string, final: bool} */
    public function batch(): array
    {
        return [...array_filter($this->safe()->except('final'), fn (mixed $value) => $value !== null && $value !== ''), 'final' => $this->boolean('final')];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeDecimals(['weight_t', 'volume_m3']);

        if (is_string($reference = $this->input('reference'))) {
            $this->merge(['reference' => trim($reference) === '' ? null : trim($reference)]);
        }
    }
}
