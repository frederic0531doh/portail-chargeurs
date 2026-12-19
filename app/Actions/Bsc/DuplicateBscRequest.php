<?php

namespace App\Actions\Bsc;

use App\Enums\BscStatus;
use App\Exceptions\ActionRefused;
use App\Models\BscRequest;
use App\Models\User;
use App\Support\Bsc\BscFields;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * « Refaire une demande » : nouveau brouillon avec les informations d'un BSC refusé, qui ne change pas. Seuls les champs
 * saisis par le chargeur sont repris. Un second envoi avec le même `client_uuid` renvoie le brouillon déjà créé :
 * `$draft->wasRecentlyCreated` distingue les deux cas.
 */
class DuplicateBscRequest
{
    public function __construct(private CreateBscDraft $create) {}

    /** @return array<string, array<int, mixed>> */
    public static function rules(BscRequest $bsc): array
    {
        // L'identifiant du dossier refusé rendrait ce dossier au lieu d'un brouillon.
        return ['client_uuid' => ['required', 'uuid', Rule::notIn(array_filter([$bsc->client_uuid]))]];
    }

    /** @param  string  $clientUuid  nouveau pour chaque copie */
    public function handle(BscRequest $bsc, User $user, string $clientUuid): BscRequest
    {
        Gate::forUser($user)->authorize('duplicate', $bsc);
        $bsc->refresh();

        if ($bsc->status !== BscStatus::Rejected) {
            throw ActionRefused::because('bsc.not_rejected', ['status' => $bsc->status->label()]);
        }

        $key = Validator::make(['client_uuid' => strtolower($clientUuid)], self::rules($bsc))->validate();

        return $this->create->handle($bsc->organization, $user, [...BscFields::reusable($bsc), ...$key], $bsc);
    }
}
