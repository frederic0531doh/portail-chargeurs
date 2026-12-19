<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Nom, téléphone et langue. L'e-mail ne se change pas ici (docs/portail/api.md). */
class UpdateProfile
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'required', ...RegisterShipper::phoneRules()],
            'locale' => ['sometimes', 'required', Rule::in(config('portail.locales'))],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function handle(User $user, array $data): User
    {
        $user->fill(Arr::only($data, ['name', 'phone', 'locale']));
        $fields = array_keys($user->getDirty());

        if ($fields !== []) {
            $user->save();
            $user->logActivity('account.updated', ['fields' => $fields], $user);
        }

        return $user;
    }
}
