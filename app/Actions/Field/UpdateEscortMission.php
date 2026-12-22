<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\LocksMission;
use App\Enums\EscortMissionStatus;
use App\Exceptions\ActionRefused;
use App\Models\EscortMission;
use App\Models\User;
use App\Support\Dut\DutFields;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Équipe, départ et trajet d'une mission qui n'est pas terminée. Seuls les champs présents changent. */
class UpdateEscortMission
{
    use LocksMission;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'team_label' => ['sometimes', 'nullable', 'string', 'max:255'],
            'departure_at' => ['sometimes', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (! is_string($value) || ! preg_match(DutFields::DEPARTURE, $value, $date) || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                    $fail('validation.date')->translate();
                }
            }],
            'route' => ['sometimes', 'nullable', 'array', 'max:20'],
            'route.*' => ['string', 'max:255'],
        ];
    }

    /** @param  array{team_label?: string|null, departure_at?: string|null, route?: list<string>|null}  $data */
    public function handle(EscortMission $mission, User $agent, array $data): EscortMission
    {
        $data = Validator::make(Arr::only($data, ['team_label', 'departure_at', 'route']), self::rules())->validate();

        return DB::transaction(function () use ($mission, $agent, $data) {
            $this->lockMission($mission, $agent);

            if (in_array($mission->status, [EscortMissionStatus::Done, EscortMissionStatus::Cancelled], true)) {
                throw ActionRefused::because('field_request.mission_closed', ['status' => $mission->status->label()]);
            }

            if (array_key_exists('departure_at', $data) && $data['departure_at'] !== null) {
                $data['departure_at'] = CarbonImmutable::parse($data['departure_at'], config('portail.timezone'))->utc();
            }

            $mission->fill($data);
            $fields = array_keys($mission->getDirty());

            if ($fields !== []) {
                $mission->save();
                $mission->logActivity('escort_mission.updated', ['fields' => $fields], $agent);
            }

            return $mission;
        });
    }
}
