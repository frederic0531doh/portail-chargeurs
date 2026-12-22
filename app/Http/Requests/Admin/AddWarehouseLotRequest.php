<?php

namespace App\Http\Requests\Admin;

use App\Actions\Field\AddWarehouseLot;
use App\Http\Requests\Admin\Concerns\NormalizesAdminInput;
use Illuminate\Foundation\Http\FormRequest;

/** Lot entré en entrepôt réel sous douane : règles du domaine. Les droits sont vérifiés par l'action métier. */
class AddWarehouseLotRequest extends FormRequest
{
    use NormalizesAdminInput;

    /** Le formulaire est sur la fiche, avec d'autres : ses erreurs restent à part. */
    protected $errorBag = 'lot';

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return AddWarehouseLot::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['description' => 'désignation', 'weight_t' => 'poids', 'volume_m3' => 'volume', 'entered_at' => 'date d’entrée'];
    }

    /** @return array{description: string, weight_t?: string|null, volume_m3?: string|null, entered_at?: string|null} */
    public function lot(): array
    {
        return array_filter($this->validated(), fn (mixed $value) => $value !== null);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeDecimals(['weight_t', 'volume_m3']);

        if ($this->input('entered_at') === '') {
            $this->merge(['entered_at' => null]);
        }
    }
}
