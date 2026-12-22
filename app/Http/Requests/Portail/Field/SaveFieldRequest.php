<?php

namespace App\Http\Requests\Portail\Field;

use App\Enums\FieldRequestType;
use App\Http\Controllers\Portail\Support\FieldScreen;
use App\Models\FieldRequest;
use App\Support\Field\FieldRequestFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Demande de terrain : brouillon, ou brouillon puis envoi à l'OIC (`suite=envoyer`). Le type vient de l'adresse (création)
 * ou de la demande (modification). Seule la copie validée est mise en forme (`FieldRequestFields::normalize`) : après
 * une erreur, la page réaffiche la saisie d'origine. À l'écran, la date et l'heure souhaitées sont deux champs, et
 * « Convoi ou DUT » (escorte) un seul choix ; pour le domaine, `requested_for`, `details.convoy_uuid` et
 * `details.dut_uuid`. Pour un envoi, les champs exigés sont contrôlés ici d'abord ; SubmitFieldRequest refait le contrôle
 * complet (date passée, liens toujours valables).
 */
class SaveFieldRequest extends FormRequest
{
    /** Valeur du bouton `suite` qui envoie la demande après l'enregistrement. */
    public const SUBMIT = 'envoyer';

    public function submitting(): bool
    {
        return $this->input('suite') === self::SUBMIT;
    }

    public function fieldType(): FieldRequestType
    {
        $request = $this->route('fieldRequest');

        return $request instanceof FieldRequest ? $request->type : FieldScreen::type((string) $this->route('type'));
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        $data = $this->only(['requested_for', 'details']);
        $details = is_array($data['details'] ?? null) ? $data['details'] : [];

        if (array_key_exists('requested_for', $data) && is_string($data['requested_for'])) {
            $date = trim($data['requested_for']);
            $time = $this->input('requested_time');
            $time = is_string($time) ? trim($time) : '';
            $data['requested_for'] = $date === '' || $time === '' ? $date : $date.'T'.$time;
        }

        if ($this->fieldType() === FieldRequestType::Escort && $this->has('escort_link')) {
            $link = $this->input('escort_link');
            $details = [...$details, ...array_fill_keys(FieldScreen::ESCORT_LINKS, null)];

            if (is_string($link) && $link !== '') {
                $kind = Str::before($link, ':');
                // Une valeur inconnue est contrôlée comme un convoi : elle donne une erreur sur le champ.
                $details[FieldScreen::ESCORT_LINKS[$kind] ?? 'convoy_uuid'] = Str::after($link, ':');
            }
        }

        if ($details !== [] || array_key_exists('details', $data)) {
            $data['details'] = $details;
        }

        return FieldRequestFields::normalize($data, $this->fieldType());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return $this->submitting() ? FieldRequestFields::submissionRules($this->fieldType()) : FieldRequestFields::rules($this->fieldType());
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'details.plates.*.regex' => __('portail.dut.errors.plate'),
            'details.plates.*.distinct' => __('portail.field.errors.plate_twice'),
            ...array_fill_keys(['details.weight_t.numeric', 'details.weight_t.gt', 'details.weight_t.decimal', 'details.volume_m3.numeric', 'details.volume_m3.gt', 'details.volume_m3.decimal'], __('portail.field.errors.measure')),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $type = $this->fieldType();

        return collect(FieldScreen::FORM[$type->value])->mapWithKeys(fn (string $key) => [
            in_array($key, ['requested_for', 'requested_time', 'escort_link'], true) ? $key : "details.{$key}" => mb_strtolower(FieldScreen::label($type, $key)),
        ])->when($type === FieldRequestType::Parking, fn ($attributes) => $attributes->put('details.plates.*', mb_strtolower(FieldScreen::label($type, 'plates'))))
            ->when($type === FieldRequestType::Escort, fn ($attributes) => $attributes->put('details.convoy_uuid', mb_strtolower(FieldScreen::label($type, 'escort_link')))
                ->put('details.dut_uuid', mb_strtolower(FieldScreen::label($type, 'escort_link'))))
            ->all();
    }
}
