<?php

namespace App\Actions\Bsc;

use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\Bsc\BscFields;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Nouveau brouillon, même vide. Avec un `client_uuid` déjà connu d'une structure de la personne (application mobile hors
 * connexion, structure active changée entre-temps), renvoie le dossier existant sans le modifier :
 * `$bsc->wasRecentlyCreated` distingue les deux cas.
 */
class CreateBscDraft
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return ['client_uuid' => ['sometimes', 'nullable', 'uuid'], ...BscFields::rules()];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  BscRequest|null  $copiedFrom  dossier d'origine, inscrit au journal (DuplicateBscRequest)
     */
    public function handle(Organization $organization, User $user, array $data = [], ?BscRequest $copiedFrom = null): BscRequest
    {
        Gate::forUser($user)->authorize('draft', $organization);

        $clientUuid = isset($data['client_uuid']) ? strtolower($data['client_uuid']) : null;
        $data = Validator::make(BscFields::normalize($data), BscFields::rules())->validate();
        $existing = fn () => $clientUuid === null ? null : $organization->bscRequests()->where('client_uuid', $clientUuid)->first()
            ?? BscRequest::query()->where('client_uuid', $clientUuid)->whereIn('organization_id', $user->organizations->modelKeys())->first();

        if ($bsc = $existing()) {
            return $bsc;
        }

        try {
            return DB::transaction(function () use ($organization, $user, $data, $clientUuid, $copiedFrom) {
                $bsc = new BscRequest([...$data, 'client_uuid' => $clientUuid]);
                $bsc->organization()->associate($organization);
                $bsc->creator()->associate($user);
                $bsc->save();
                $bsc->logActivity('bsc_request.created', $copiedFrom ? ['copied_from' => $copiedFrom->reference] : [], $user);

                return $bsc;
            });
        } catch (UniqueConstraintViolationException $e) {
            return $existing() ?? throw $e; // deux synchronisations simultanées
        }
    }
}
