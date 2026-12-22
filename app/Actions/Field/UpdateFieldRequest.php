<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\FillsFieldRequest;
use App\Actions\Field\Concerns\LocksField;
use App\Exceptions\ActionRefused;
use App\Models\FieldRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Enregistre quelques champs d'un brouillon. Le type ne change pas ; une demande envoyée ne se modifie plus. */
class UpdateFieldRequest
{
    use FillsFieldRequest, LocksField;

    /** @param  array<string, mixed>  $data */
    public function handle(FieldRequest $request, User $user, array $data): FieldRequest
    {
        return DB::transaction(function () use ($request, $user, $data) {
            $this->lockAs($user, 'update', $request);

            if (! $request->isEditable()) {
                throw ActionRefused::because('field_request.not_editable', ['status' => $request->status->label()]);
            }

            $before = $request->details ?? [];
            $this->fill($request, $request->organization, $data);
            $fields = $this->changedFields($request, $before);

            if ($fields !== []) {
                $request->save();
                $request->logActivity('field_request.updated', ['fields' => $fields], $user);
            }

            return $request;
        });
    }

    /**
     * Noms des champs modifiés, au format de la saisie (`requested_for`, `details.goods`…), jamais leurs valeurs.
     *
     * @param  array<string, mixed>  $before
     * @return list<string>
     */
    private function changedFields(FieldRequest $request, array $before): array
    {
        $after = $request->details ?? [];
        $columns = ['bsc_request_id' => 'details.bsc_uuid', 'dut_document_id' => 'details.dut_uuid', 'convoy_id' => 'details.convoy_uuid'];
        $fields = $request->isDirty('requested_for') ? ['requested_for'] : [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            if (($before[$key] ?? null) != ($after[$key] ?? null)) {
                $fields[] = $key === 'parking_id' ? 'details.parking_uuid' : "details.{$key}";
            }
        }

        foreach ($columns as $column => $field) {
            if ($request->isDirty($column)) {
                $fields[] = $field;
            }
        }

        return $fields;
    }
}
