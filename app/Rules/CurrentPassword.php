<?php

namespace App\Rules;

use App\Exceptions\ActionRefused;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Mot de passe actuel, avec un nombre d'erreurs limité par compte : une session ou un jeton volé ne permet pas de le
 * chercher, même depuis plusieurs adresses IP. À placer après `bail`, `required` et `string`.
 */
class CurrentPassword implements ValidationRule
{
    public function __construct(private User $user) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $key = 'current-password:'.$this->user->getKey();
        $minutes = config('portail.auth.password_check_minutes');

        // Compté avant la vérification : des essais simultanés ne passent pas la limite.
        if (RateLimiter::hit($key, $minutes * 60) > config('portail.auth.password_check_attempts')) {
            throw ActionRefused::because('auth.too_many_password_attempts', ['minutes' => $minutes], 429, max(1, RateLimiter::availableIn($key)));
        }

        if (! Hash::check($value, $this->user->password)) {
            $fail('validation.current_password')->translate();

            return;
        }

        RateLimiter::clear($key);
    }
}
