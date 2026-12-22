<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\FillsFieldRequest;
use App\Enums\FieldRequestType;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\Field\FieldRequestFields;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Nouvelle demande en brouillon, même vide, d'un type choisi une fois pour toutes. Avec un `client_uuid` déjà connu d'une
 * structure de la personne, renvoie la demande existante sans la modifier : `$request->wasRecentlyCreated` distingue les
 * deux cas.
 */
class CreateFieldRequest
{
    use FillsFieldRequest;

    /** @return array<string, array<int, mixed>> */
    public static function rules(?FieldRequestType $type = null): array
    {
        return [
            'type' => ['required', Rule::enum(FieldRequestType::class)],
            'client_uuid' => ['sometimes', 'nullable', 'uuid'],
            ...($type ? FieldRequestFields::rules($type) : []),
        ];
    }

    /** @param  array<string, mixed>  $data  `requested_for`, `details`, `client_uuid` */
    public function handle(Organization $organization, User $user, FieldRequestType $type, array $data = []): FieldRequest
    {
        Gate::forUser($user)->authorize('draft', $organization);

        $clientUuid = isset($data['client_uuid']) ? strtolower($data['client_uuid']) : null;
        $existing = fn () => $clientUuid === null ? null : $organization->fieldRequests()->where('client_uuid', $clientUuid)->first()
            ?? FieldRequest::query()->where('client_uuid', $clientUuid)->whereIn('organization_id', $user->organizations->modelKeys())->first();

        if ($request = $existing()) {
            return $request;
        }

        try {
            return DB::transaction(function () use ($organization, $user, $type, $data, $clientUuid) {
                $request = new FieldRequest(['client_uuid' => $clientUuid, 'type' => $type]);
                $request->organization()->associate($organization);
                $this->fill($request, $organization, $data);
                $request->creator()->associate($user);
                $request->save();
                $request->logActivity('field_request.created', ['type' => $type->value], $user);

                return $request;
            });
        } catch (UniqueConstraintViolationException $e) {
            return $existing() ?? throw $e; // deux synchronisations simultanées
        }
    }
}
