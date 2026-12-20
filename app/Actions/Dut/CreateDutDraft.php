<?php

namespace App\Actions\Dut;

use App\Actions\Dut\Concerns\FillsDut;
use App\Models\DutDocument;
use App\Models\Organization;
use App\Models\User;
use App\Support\Dut\DutFields;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Nouveau brouillon, même vide. Avec un `client_uuid` déjà connu d'une structure de la personne, renvoie le DUT existant
 * sans le modifier : `$dut->wasRecentlyCreated` distingue les deux cas.
 */
class CreateDutDraft
{
    use FillsDut;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return ['client_uuid' => ['sometimes', 'nullable', 'uuid'], ...DutFields::rules()];
    }

    /** @param  array<string, mixed>  $data */
    public function handle(Organization $organization, User $user, array $data = []): DutDocument
    {
        Gate::forUser($user)->authorize('draft', $organization);

        $clientUuid = isset($data['client_uuid']) ? strtolower($data['client_uuid']) : null;
        $existing = fn () => $clientUuid === null ? null : $organization->dutDocuments()->where('client_uuid', $clientUuid)->first()
            ?? DutDocument::query()->where('client_uuid', $clientUuid)->whereIn('organization_id', $user->organizations->modelKeys())->first();

        if ($dut = $existing()) {
            return $dut;
        }

        try {
            return DB::transaction(function () use ($organization, $user, $data, $clientUuid) {
                $dut = $this->fill(new DutDocument(['client_uuid' => $clientUuid]), $organization, $data);
                $dut->organization()->associate($organization);
                $dut->creator()->associate($user);
                $dut->save();
                $dut->logActivity('dut_document.created', by: $user);

                return $dut;
            });
        } catch (UniqueConstraintViolationException $e) {
            return $existing() ?? throw $e; // deux synchronisations simultanées
        }
    }
}
