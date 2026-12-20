<?php

namespace App\Actions\Dut;

use App\Actions\Dut\Concerns\FillsDut;
use App\Actions\Dut\Concerns\LocksDut;
use App\Exceptions\ActionRefused;
use App\Models\DutDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Enregistre quelques champs d'un brouillon. Un DUT émis ne se modifie plus. */
class UpdateDutDraft
{
    use FillsDut, LocksDut;

    /** @param  array<string, mixed>  $data */
    public function handle(DutDocument $dut, User $user, array $data): DutDocument
    {
        return DB::transaction(function () use ($dut, $user, $data) {
            $this->lockAs($user, 'update', $dut);

            if (! $dut->isEditable()) {
                throw ActionRefused::because('dut.not_editable', ['status' => $dut->status->label()]);
            }

            $fields = array_keys($this->fill($dut, $dut->organization, $data)->getDirty());

            if ($fields !== []) {
                $dut->save();
                $dut->logActivity('dut_document.updated', ['fields' => $fields], $user);
            }

            return $dut;
        });
    }
}
