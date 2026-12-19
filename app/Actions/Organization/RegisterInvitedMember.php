<?php

namespace App\Actions\Organization;

use App\Actions\Account\RegisterShipper;
use App\Actions\Organization\Concerns\JoinsOrganization;
use App\Exceptions\ActionRefused;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Une personne sans compte le crée depuis son invitation et rejoint la structure. L'adresse est celle de l'invitation,
 * jamais celle du formulaire : le lien y a été reçu, elle est donc vérifiée. L'appelant ouvre ensuite la session.
 */
class RegisterInvitedMember
{
    use JoinsOrganization;

    /**
     * Mêmes règles que l'inscription.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return Arr::only(RegisterShipper::rules(), ['name', 'phone', 'password', 'terms_accepted']);
    }

    /** @param  array<string, mixed>  $data */
    public function handle(string $token, array $data, string $locale): User
    {
        RegisterShipper::ensureOpen();
        $data = Validator::make($data, self::rules())->validate();

        try {
            return DB::transaction(function () use ($token, $data, $locale) {
                $invitation = $this->lockInvitation($token);

                if ($invitation->hasAccount()) {
                    throw ActionRefused::because('invitation.account_exists');
                }

                $user = RegisterShipper::newAccount([...$data, 'email' => $invitation->email], $locale);
                $user->forceFill(['email_verified_at' => now()])->save();
                $this->join($invitation, $user);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ActionRefused::because('invitation.account_exists'); // compte créé entre-temps
        }
    }
}
